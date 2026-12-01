<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Middleware\PreventChangesInDemo;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Contracts\UpdatesUserPasswords;
use Laravel\Fortify\Contracts\UpdatesUserProfileInformation;
use Laravel\Fortify\Features;
use Laravel\Fortify\Http\Controllers\ConfirmedTwoFactorAuthenticationController;
use Laravel\Fortify\Http\Controllers\RecoveryCodeController;
use Laravel\Fortify\Http\Controllers\TwoFactorAuthenticationController;
use Laravel\Fortify\Http\Controllers\TwoFactorQrCodeController;
use Laravel\Fortify\Http\Controllers\TwoFactorSecretKeyController;
use Laravel\Passkeys\Http\Controllers\PasskeyRegistrationController;

/**
 * ProfileController
 *
 * The signed-in user's own account (app/profile/index): profile information, password, two-factor authentication,
 * browser sessions, passkeys and the Collect app's devices (AppDevicesController). Fortify's actions and controllers do the work;
 * two-factor, passkeys, sessions and devices sit behind password.confirm, which the page answers with its confirm-password modal (a 423 from any of them).
 */
class ProfileController extends Controller
{
    /** The profile page. */
    public function index(Request $request)
    {
        $this->user = $request->user()->load('role');
        $this->twoFactor = Features::enabled(Features::twoFactorAuthentication());
        $this->passkeysEnabled = Features::enabled(Features::passkeys());
        $this->passkeys = $this->passkeysEnabled ? $this->user->passkeys()->latest()->get() : collect();
        $this->sessionsListed = config('session.driver') === 'database';
        $this->sessions = $this->sessionsListed ? $this->sessions($request) : collect();
        $this->devices = AppDevicesController::devicesOf($request);

        return view('app.profile.index', $this->data);
    }

    /**
     * Saves the name, email and language. A changed email is unconfirmed again (while email verification is on), so that sends
     * them to confirm it.
     */
    public function update(Request $request, UpdatesUserProfileInformation $updater)
    {
        $user = $request->user();
        $updater->update($user, $request->only('name', 'email', 'locale'));
        if ($user->wasChanged('email')) {
            Audit::record('account.email_changed', $user, ['email' => ['from' => $user->getPrevious()['email'] ?? null, 'to' => $user->email]], workspace: false);
        }

        $mustConfirm = Features::enabled(Features::emailVerification()) && ! $user->hasVerifiedEmail();
        $this->redirect = $mustConfirm ? route('auth.verify-email') : url()->previous();

        return $this->jsonSuccess($mustConfirm ? __('Profile saved. Confirm your new email to carry on.') : __('Profile saved'));
    }

    /** Changes the password. The user's other sessions end with the old password; this one carries on. */
    public function password(Request $request, UpdatesUserPasswords $updater)
    {
        $user = $request->user();
        $updater->update($user, $request->only('current_password', 'password', 'password_confirmation'));
        Audit::record('account.password_changed', $user, workspace: false);

        $this->otherSessions($request)?->delete();

        $this->redirect = url()->previous();

        return $this->jsonSuccess(__('Password changed. Your other devices are signed out.'));
    }

    /**
     * Signs out a device: every other session from that browser and address (its key, deviceKey). On this device it
     * ends only the older sessions; this one signs out through Log out instead.
     */
    public function destroySession(Request $request, string $device)
    {
        $ids = $this->otherSessions($request)?->get(['id', 'user_agent', 'ip_address'])
            ->filter(fn ($session) => self::deviceKey($session) === $device)->pluck('id');

        if (! $ids || $ids->isEmpty()) {
            return $this->jsonError(__('That session has already ended'), 404);
        }
        $this->otherSessions($request)->whereIn('id', $ids)->delete();
        Audit::record('account.sessions_ended', $request->user(), ['sessions' => $ids->count()], workspace: false);

        return $this->jsonSuccess(trans_choice(':count session signed out|:count sessions signed out', $ids->count(), ['count' => $ids->count()]));
    }

    /** Signs out every other device the user is signed in on. */
    public function destroyOtherSessions(Request $request)
    {
        $count = (int) $this->otherSessions($request)?->delete();
        if ($count) {
            Audit::record('account.sessions_ended', $request->user(), ['sessions' => $count], workspace: false);
        }

        $this->redirect = url()->previous();

        return $this->jsonSuccess($count ? trans_choice(':count other device signed out|:count other devices signed out', $count, ['count' => $count]) : __('No other devices were signed in'));
    }

    /**
     * The user's live sessions as devices (one browser at one address each, every sign-in there a session of its own),
     * this device first, then the most recently active: { key, current, ip_address, last_active, device, mobile,
     * sessions, others }; `others` counts the device's sessions besides this one.
     */
    private function sessions(Request $request): Collection
    {
        $currentId = $request->session()->getId();
        // this request's own device: on a fresh sign-in (a "remember me" one, say) its session isn't stored until the
        // response goes, so it's known by its browser and address too
        $here = (object) ['user_agent' => (string) $request->userAgent(), 'ip_address' => $request->ip(), 'last_activity' => now()->getTimestamp()];
        $hereKey = self::deviceKey($here);

        $rows = DB::connection(config('session.connection'))
            ->table(config('session.table', 'sessions'))
            ->where('user_id', $request->user()->id)
            ->where('last_activity', '>=', self::liveSince())
            ->orderByDesc('last_activity')
            ->get();

        $devices = $rows->groupBy(fn ($session) => self::deviceKey($session));
        if (! $devices->has($hereKey)) {
            $devices->prepend(collect(), $hereKey);
        }

        return $devices->map(function (Collection $group, string $key) use ($currentId, $hereKey, $here) {
            $current = $key === $hereKey || $group->contains('id', $currentId);
            $latest = $current ? $here : $group->first();

            return (object) [
                'key' => $key,
                'current' => $current,
                'ip_address' => $latest->ip_address,
                'last_active' => Carbon::createFromTimestamp($latest->last_activity),
                'device' => self::describeUserAgent($latest->user_agent),
                'mobile' => (bool) preg_match('/iPhone|iPad|Android|Mobile/', (string) $latest->user_agent),
                'sessions' => $group->count(),
                // this device's sessions besides the one in use (not stored yet on a fresh sign-in)
                'others' => $current ? $group->where('id', '!=', $currentId)->count() : $group->count(),
            ];
        })
            ->sortByDesc('current')
            ->values();
    }

    /**
     * A device's key: its browser and address, hashed, so the page names devices without showing session ids (which
     * are what the session cookie carries).
     */
    private static function deviceKey(object $session): string
    {
        return substr(hash('sha256', $session->user_agent.'|'.$session->ip_address), 0, 20);
    }

    /** The user's sessions on other devices, as a query; null when sessions aren't kept in the database. */
    private function otherSessions(Request $request)
    {
        if (config('session.driver') !== 'database') {
            return null;
        }

        return DB::connection(config('session.connection'))
            ->table(config('session.table', 'sessions'))
            ->where('user_id', $request->user()->id)
            ->where('id', '!=', $request->session()->getId())
            ->where('last_activity', '>=', self::liveSince());
    }

    /**
     * Sessions idle longer than session.lifetime have expired; Laravel only sweeps their rows now and then
     * (session.lottery), so they're filtered out here rather than listed as signed-in devices.
     */
    private static function liveSince(): int
    {
        return now()->subMinutes((int) config('session.lifetime'))->getTimestamp();
    }

    /** A raw user agent as "Browser on Platform" (Chrome on Windows); a friendly label, not a full parser. */
    private static function describeUserAgent(?string $userAgent): string
    {
        $userAgent ??= '';

        $browser = match (true) {
            str_contains($userAgent, 'Edg/') => 'Edge',
            str_contains($userAgent, 'OPR/') || str_contains($userAgent, 'Opera') => 'Opera',
            str_contains($userAgent, 'Firefox/') => 'Firefox',
            str_contains($userAgent, 'HeadlessChrome/') => 'Headless Chrome',
            str_contains($userAgent, 'Chrome/') => 'Chrome',
            str_contains($userAgent, 'Safari/') => 'Safari',
            default => null,
        };

        $platform = match (true) {
            str_contains($userAgent, 'iPhone') => 'iPhone',
            str_contains($userAgent, 'iPad') => 'iPad',
            str_contains($userAgent, 'Android') => 'Android',
            str_contains($userAgent, 'Windows') => 'Windows',
            str_contains($userAgent, 'Macintosh') || str_contains($userAgent, 'Mac OS X') => 'Mac',
            str_contains($userAgent, 'Linux') => 'Linux',
            default => null,
        };

        return match (true) {
            $browser && $platform => __(':browser on :platform', ['browser' => $browser, 'platform' => $platform]),
            $browser !== null => $browser,
            $platform !== null => $platform,
            default => __('Unknown device'),
        };
    }

    /** Registers the profile routes. */
    public static function routes(): void
    {
        Route::get('/', [self::class, 'index'])->name('profile');
        // a demo install (SURVEYR_DEMO) keeps its shared account as it is: profile, password, two-factor, passkeys, sessions
        Route::post('/', [self::class, 'update'])->middleware(PreventChangesInDemo::class)->name('profile.update');
        Route::post('/password', [self::class, 'password'])->middleware(PreventChangesInDemo::class)->name('profile.password');

        // a page visit lands on auth/confirm-password; the profile page's fetches get a 423 and ask in a modal
        Route::middleware('password.confirm:auth.confirm-password')->group(function () {
            Route::middleware(PreventChangesInDemo::class)->group(fn () => self::signInRoutes());

            AppDevicesController::routes();
        });
    }

    /** The routes that change how the account signs in: two-factor, passkeys and its other sessions. */
    private static function signInRoutes(): void
    {
        if (Features::enabled(Features::twoFactorAuthentication())) {
            Route::post('/two-factor', [TwoFactorAuthenticationController::class, 'store'])->name('profile.two-factor.enable');
            Route::post('/two-factor/confirm', [ConfirmedTwoFactorAuthenticationController::class, 'store'])->name('profile.two-factor.confirm');
            Route::post('/two-factor/disable', [TwoFactorAuthenticationController::class, 'destroy'])->name('profile.two-factor.disable');
            Route::get('/two-factor/qr-code', [TwoFactorQrCodeController::class, 'show'])->name('profile.two-factor.qr-code');
            Route::get('/two-factor/secret-key', [TwoFactorSecretKeyController::class, 'show'])->name('profile.two-factor.secret-key');
            Route::get('/two-factor/recovery-codes', [RecoveryCodeController::class, 'index'])->name('profile.two-factor.recovery-codes');
            Route::post('/two-factor/recovery-codes', [RecoveryCodeController::class, 'store'])->name('profile.two-factor.recovery-codes.regenerate');
        }

        if (Features::enabled(Features::passkeys())) {
            Route::get('/passkeys/options', [PasskeyRegistrationController::class, 'index'])->name('profile.passkeys.options');
            Route::post('/passkeys', [PasskeyRegistrationController::class, 'store'])->name('profile.passkeys.store');
            Route::post('/passkeys/{passkey}/delete', [PasskeyRegistrationController::class, 'destroy'])->name('profile.passkeys.destroy');
        }

        Route::post('/sessions/others/logout', [self::class, 'destroyOtherSessions'])->name('profile.sessions.destroy-others');
        Route::post('/sessions/{device}/logout', [self::class, 'destroySession'])->name('profile.sessions.destroy');
    }
}
