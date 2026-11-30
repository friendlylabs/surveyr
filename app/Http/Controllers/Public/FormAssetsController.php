<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\FormAsset;
use App\Support\AssetStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\HeaderUtils;

/**
 * FormAssetsController (public)
 *
 * The images forms use (FormAsset), at the app's own stable address, /form/{form}/assets/{asset}: public, as the forms
 * that show them are. One kept in a public bucket is sent on to its public address there; one kept on this server is
 * sent by the app. Either way it's cached for a long time: an image never changes at its address (a new one gets a new
 * address). Only the form's own images answer at its address.
 */
class FormAssetsController extends Controller
{
    /** How long browsers and caches keep an image (or where it went), in seconds. */
    const CACHE_SECONDS = 2592000;

    /** An image of the form. */
    public function show(string $form, string $asset): BinaryFileResponse|RedirectResponse
    {
        $image = FormAsset::withoutGlobalScopes()->where('hash', $asset)
            ->whereHas('form', fn ($query) => $query->withoutGlobalScopes()->where('hash', $form))
            ->firstOrFail();
        $cache = 'public, max-age='.self::CACHE_SECONDS.', immutable';

        if ($url = AssetStorage::url($image->disk, $image->path)) {
            return redirect()->away($url)->header('Cache-Control', $cache);
        }

        abort_unless($image->storage()->exists($image->path), 404);
        $fallback = str($image->name)->ascii()->replace(['/', '\\', '%', '"'], '-')->value() ?: 'image';

        return new BinaryFileResponse($image->storage()->path($image->path), 200, [
            'Content-Type' => $image->type,
            'Content-Disposition' => HeaderUtils::makeDisposition('inline', $image->name, $fallback),
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; sandbox",
            'Cache-Control' => $cache,
        ], true);
    }

    /** Registers the route (inside the /form prefix, routes/web.php). */
    public static function routes(): void
    {
        Route::get('/{form}/assets/{asset}', [self::class, 'show'])->where(['form' => '[0-9a-f]{20}', 'asset' => '[0-9a-f]{20}'])->name('public.forms.asset');
    }
}
