<?php

namespace App\Support\Api;

use App\Models\PersonalAccessToken;
use App\Models\User;
use BaconQrCode\Renderer\Color\Rgb;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\Fill;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Laravel\Sanctum\NewAccessToken;

/**
 * AppSignIn
 *
 * The Collect app signing in on a device: with the person's email and password (and two-factor code), or by scanning
 * a code shown on their profile while they're signed in on the web. A code works once, for CODE_MINUTES minutes, and
 * is kept only as its hash. Either way the device gets its own token (kind app, named after the device), with only
 * what collecting needs (ABILITIES); the person signs a device out from their profile.
 *   AppSignIn::code($user)         a new sign-in code
 *   AppSignIn::link($code)         what the QR code holds: surveyr://sign-in?server=…&code=…
 *   AppSignIn::redeem($code)       the person the code was made for, once
 *   AppSignIn::issue($user, $name) the device's token
 */
class AppSignIn
{
    /** How long a sign-in code works, in minutes. */
    const CODE_MINUTES = 5;

    /** Most devices a person keeps signed in. */
    const MAX_DEVICES = 20;

    /** What the app's token may do. */
    const ABILITIES = [Abilities::FORMS_READ, Abilities::RESPONSES_WRITE, Abilities::ZONES_READ];

    /** A new sign-in code for the person, working once for CODE_MINUTES minutes. */
    public static function code(User $user): string
    {
        $code = Str::random(40);
        Cache::put(self::cacheKey($code), $user->id, now()->addMinutes(self::CODE_MINUTES));

        return $code;
    }

    /** The person the code was made for; the code stops working. Null when it's wrong, used or expired. */
    public static function redeem(string $code): ?User
    {
        $id = Cache::pull(self::cacheKey($code));

        return $id ? User::find($id) : null;
    }

    /** What the QR code holds: the API's address and the code, under the app's own scheme. */
    public static function link(string $code): string
    {
        return 'surveyr://sign-in?'.http_build_query(['server' => url('/api/v2'), 'code' => $code]);
    }

    /** The link as a QR code (SVG). */
    public static function qrSvg(string $link): string
    {
        $svg = (new Writer(new ImageRenderer(
            new RendererStyle(192, 0, null, null, Fill::uniformColor(new Rgb(255, 255, 255), new Rgb(17, 24, 39))),
            new SvgImageBackEnd,
        )))->writeString($link);

        return trim(substr($svg, strpos($svg, "\n") + 1));
    }

    /** Whether the person may sign in on another device. */
    public static function hasRoom(User $user): bool
    {
        return $user->tokens()->ofKind(PersonalAccessToken::KIND_APP)->count() < self::MAX_DEVICES;
    }

    /** The device's token, named after it. */
    public static function issue(User $user, string $device): NewAccessToken
    {
        return $user->createToken(Str::limit(trim($device), 80, '') ?: __('Collect app'), self::ABILITIES, null, PersonalAccessToken::KIND_APP);
    }

    /** Where a code waits: by its hash, so the cache never holds a working code. */
    private static function cacheKey(string $code): string
    {
        return 'app-sign-in:'.hash('sha256', $code);
    }
}
