<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Api\AppSignIn;
use App\Support\Audit;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;

/**
 * SignInController
 *
 * The Collect app signing in on a device (AppSignIn), without a token yet: with an email and password, plus the
 * person's two-factor code (or a recovery code) when they use two-factor; or with a code scanned from their profile.
 * Both answer with the device's token, shown once, and who it belongs to. Signing out ends the device's token.
 */
#[Group('Auth', 'Signing the Collect app in on a device, and out again.', weight: 0)]
class SignInController extends Controller
{
    /**
     * Sign in with a password.
     *
     * Gives the device its own token. Someone using two-factor gets 422 with `two_factor: true` first: send the same
     * request again with `code`, or a `recovery_code`.
     *
     * @unauthenticated
     */
    public function password(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['required', 'string', 'max:80'],
            'code' => ['nullable', 'string', 'max:16'],
            'recovery_code' => ['nullable', 'string', 'max:64'],
        ]);

        $user = User::where('email', $data['email'])->first();
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }
        $this->checkCanSignIn($user);

        if (Features::enabled(Features::twoFactorAuthentication()) && $user->hasEnabledTwoFactorAuthentication()) {
            if (blank($data['code'] ?? null) && blank($data['recovery_code'] ?? null)) {
                return response()->json([
                    'success' => false,
                    'two_factor' => true,
                    'message' => __('Enter the code from your authenticator app, or one of your recovery codes.'),
                ], 422);
            }
            if (! $this->passesTwoFactor($user, $data['code'] ?? null, $data['recovery_code'] ?? null)) {
                throw ValidationException::withMessages(['code' => __('That code isn\'t right. Try the newest one from your app.')]);
            }
        }

        return $this->signedIn($user, $data['device_name']);
    }

    /**
     * Sign in with a QR code.
     *
     * Gives the device its own token, for the code in the QR shown under Profile › Collect app. A code works once, for
     * 5 minutes.
     *
     * @unauthenticated
     */
    public function code(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:64'],
            'device_name' => ['required', 'string', 'max:80'],
        ]);

        $user = AppSignIn::redeem($data['code']);
        if (! $user) {
            throw ValidationException::withMessages(['code' => __('This code has expired or was already used. Show a new one on your profile.')]);
        }
        $this->checkCanSignIn($user);

        return $this->signedIn($user, $data['device_name']);
    }

    /**
     * Sign out.
     *
     * Ends this device's token.
     */
    public function signOut(Request $request): JsonResponse
    {
        Audit::record('device.signed_out', $request->user()->currentAccessToken(), workspace: false);
        $request->user()->currentAccessToken()->delete();

        return $this->jsonSuccess(__('Signed out'));
    }

    /** A disabled account, or one whose address isn't confirmed while that's required, can't sign in. */
    private function checkCanSignIn(User $user): void
    {
        abort_if($user->isDisabled(), 403, __('This account is disabled. Ask an admin to enable it.'));
        abort_if(Features::enabled(Features::emailVerification()) && ! $user->hasVerifiedEmail(), 403, __('Confirm your email address first.'));
    }

    /** Whether the two-factor code is right, or the recovery code is one of the person's (then used up). */
    private function passesTwoFactor(User $user, ?string $code, ?string $recoveryCode): bool
    {
        if (filled($code)) {
            return app(TwoFactorAuthenticationProvider::class)->verify(Fortify::currentEncrypter()->decrypt($user->two_factor_secret), $code);
        }

        $match = collect($user->recoveryCodes())->first(fn (string $known) => hash_equals($known, (string) $recoveryCode));
        if ($match) {
            $user->replaceRecoveryCode($match);
        }

        return $match !== null;
    }

    /** The device's token and who it belongs to. */
    private function signedIn(User $user, string $device): JsonResponse
    {
        if (! AppSignIn::hasRoom($user)) {
            return $this->jsonError(__('You\'re signed in on :count devices already. Sign one out from your profile first.', ['count' => AppSignIn::MAX_DEVICES]), 409);
        }
        $token = AppSignIn::issue($user, $device);
        Audit::record('device.signed_in', $token->accessToken, ['method' => request()->routeIs('api.v2.auth.code') ? 'qr code' : 'password'], workspace: false, actor: $user);

        return response()->json(['data' => [
            'token' => $token->plainTextToken,
            'abilities' => $token->accessToken->abilities,
            'user' => ['id' => $user->hash, 'name' => $user->name, 'email' => $user->email],
        ]], 201);
    }

    /** Registers the sign-in routes (no token needed: AppServiceProvider::routesRegistrar). */
    public static function routes(): void
    {
        Route::post('/password', [self::class, 'password'])->middleware('throttle:api-sign-in')->name('password');
        Route::post('/code', [self::class, 'code'])->middleware('throttle:api-sign-in')->name('code');
    }

    /** Registers signing out (with the device's token, routes/api_v2.php). */
    public static function signOutRoutes(): void
    {
        Route::post('/auth/sign-out', [self::class, 'signOut'])->name('auth.sign-out');
    }
}
