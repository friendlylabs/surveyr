<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Upload;
use App\Support\FileStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\HeaderUtils;

/**
 * FilesController (public)
 *
 * Uploaded files, never public. The app checks who may see a file and sends it (send(): FormResponsesController for
 * the team, through its own routes); a respondent's preview of what they just uploaded comes here through a signed
 * link. A file kept on this server is sent by the app with range requests answered, so audio and video seek and play
 * in every browser (Safari asks for ranges); one kept in S3 or R2 is passed on to that storage's own signed link. Images,
 * PDFs and recordings open in the browser; anything else downloads, and nothing served runs scripts (sandboxed, never
 * sniffed).
 */
class FilesController extends Controller
{
    /** Types shown (or played) in the browser; the rest download. Recordings play in the Microphone question's player. */
    const INLINE = [
        'image/png', 'image/jpeg', 'image/gif', 'image/webp', 'application/pdf',
        'audio/webm', 'video/webm', 'audio/mp4', 'audio/mpeg', 'audio/ogg', 'audio/wav',
    ];

    /** How long a storage's own signed link works, in minutes: long enough to play a recording through and seek in it. */
    const STORAGE_LINK_MINUTES = 60;

    /** A respondent's preview of an upload (the signed link FormsController@upload hands out). */
    public function upload(string $upload): BinaryFileResponse|RedirectResponse
    {
        return self::send(Upload::withoutGlobalScopes()->where('hash', $upload)->firstOrFail());
    }

    /**
     * Sends an upload, once whoever asked has been checked: from this server (ranges answered), or off to its storage's
     * own signed link.
     */
    public static function send(Upload $file): BinaryFileResponse|RedirectResponse
    {
        [$type, $disposition] = self::presented($file->type, $file->name);

        if (FileStorage::signsUrls($file->disk)) {
            return redirect()->away($file->storage()->temporaryUrl($file->path, now()->addMinutes(self::STORAGE_LINK_MINUTES), [
                'ResponseContentType' => $type,
                'ResponseContentDisposition' => $disposition,
            ]));
        }

        abort_unless($file->storage()->exists($file->path), 404);

        return new BinaryFileResponse($file->storage()->path($file->path), 200, self::headers($type, $disposition), false);
    }

    /**
     * How a file is sent: its type and disposition (inline for the safe types, otherwise a download).
     *
     * @return array{0: string, 1: string}
     */
    private static function presented(string $type, string $name): array
    {
        $inline = in_array($type, self::INLINE, true);
        $fallback = str($name)->ascii()->replace(['/', '\\', '%', '"'], '-')->value() ?: 'file';

        return [$inline ? $type : 'application/octet-stream', HeaderUtils::makeDisposition($inline ? 'inline' : 'attachment', $name, $fallback)];
    }

    /** @return array<string, string> */
    private static function headers(string $type, string $disposition): array
    {
        return [
            'Content-Type' => $type,
            'Content-Disposition' => $disposition,
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; sandbox",
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=300',
        ];
    }

    /** Registers the file routes (inside the /files prefix, routes/web.php); each needs a valid, unexpired signature. */
    public static function routes(): void
    {
        Route::get('/uploads/{upload}', [self::class, 'upload'])->middleware('signed')->name('files.upload');
    }
}
