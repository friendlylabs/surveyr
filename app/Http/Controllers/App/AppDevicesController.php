<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\PersonalAccessToken;
use App\Support\Api\AppSignIn;
use App\Support\Audit;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/**
 * AppDevicesController
 *
 * The Collect app's devices, listed with the browser sessions on the profile (their app tokens, AppSignIn): a QR code
 * that signs the app in on one more (opened from the sidebar's QR button), and signing a device out. Behind
 * password.confirm, like the page's other security sections, since the code is as good as the password for a few
 * minutes.
 */
class AppDevicesController extends Controller
{
    /** A new sign-in code, as a QR code (pages/account.js shows it with its countdown, from the sidebar's QR button). */
    public function code(Request $request): JsonResponse
    {
        $link = AppSignIn::link(AppSignIn::code($request->user()));
        $this->qr = AppSignIn::qrSvg($link);
        $this->link = $link;
        $this->expiresIn = AppSignIn::CODE_MINUTES * 60;

        return $this->jsonSuccess(__('Scan it with the Collect app'));
    }

    /** Signs a device out: the app there stops working at once. */
    public function destroy(Request $request, string $device): JsonResponse
    {
        $signedOut = $request->user()->tokens()->ofKind(PersonalAccessToken::KIND_APP)->where('hash', $device)->first();
        $deleted = $request->user()->tokens()->ofKind(PersonalAccessToken::KIND_APP)->where('hash', $device)->delete();
        if (! $deleted) {
            return $this->jsonError(__('That device is already signed out'), 404);
        }
        Audit::record('device.signed_out', $signedOut, workspace: false);

        return $this->jsonSuccess(__('Device signed out'));
    }

    /**
     * The devices the person is signed in to the app on, most recently used first.
     *
     * @return Collection<int, PersonalAccessToken>
     */
    public static function devicesOf(Request $request): Collection
    {
        return $request->user()->tokens()->ofKind(PersonalAccessToken::KIND_APP)
            ->orderByRaw('last_used_at is null')->latest('last_used_at')->latest()->get();
    }

    /** Registers the routes (inside the profile prefix, behind password.confirm). */
    public static function routes(): void
    {
        Route::post('/devices/code', [self::class, 'code'])->name('profile.devices.code');
        Route::post('/devices/{device}/sign-out', [self::class, 'destroy'])->name('profile.devices.destroy');
    }
}
