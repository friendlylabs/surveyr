<?php

namespace App\Support;

use Closure;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * AssetStorage
 *
 * Where images used in forms themselves are kept (FormAsset: logos, backgrounds, pictures in questions): public by
 * nature, so a bucket that serves them to anyone, unlike respondents' files (FileStorage), which are never public. On
 * this server (storage/app/assets, sent by the app), in a public Amazon S3 bucket (or any S3-compatible store) or in a
 * public Cloudflare R2 bucket, at its public address (the bucket's own, a custom domain or a CDN). The keys can be the
 * upload storage's (same_keys) or their own. Chosen in Admin › Settings › Storage › Public assets (stored encrypted in
 * Settings). Forms never hold these addresses: an image is reached through the app's stable one, which sends it on here.
 *
 *   AssetStorage::url($asset->disk, $asset->path); // the image at its public address (null on this server)
 */
class AssetStorage
{
    /** The storages, by key. */
    const DRIVERS = ['local', 's3', 'r2'];

    /** The details each storage takes when it has its own keys; with same_keys the connection comes from FileStorage. */
    const FIELDS = [
        's3' => ['key', 'secret', 'region', 'bucket', 'endpoint', 'path_style'],
        'r2' => ['account', 'key', 'secret', 'bucket'],
    ];

    /** The connection details shared with the upload storage when same_keys is on (the bucket is always its own). */
    const SHARED = ['key', 'secret', 'account', 'endpoint', 'path_style', 'region'];

    /** @var array<string, FilesystemAdapter> */
    private static array $disks = [];

    /** Stands in for test(), in tests. */
    private static ?Closure $tester = null;

    private static bool $faked = false;

    /** The storage new images go to. */
    public static function active(): string
    {
        $driver = Settings::get('assets.driver');

        return in_array($driver, self::DRIVERS, true) ? $driver : 'local';
    }

    /** Whether the upload storage's keys are used (on by default). */
    public static function sameKeys(): bool
    {
        return (bool) Settings::get('assets.same_keys', true);
    }

    /** The public address images are served from (an S3 or R2 bucket's), or null. */
    public static function publicUrl(): ?string
    {
        $url = Settings::get('assets.url');

        return is_string($url) && $url !== '' ? rtrim($url, '/') : null;
    }

    /**
     * A storage's details as saved for public assets (secrets included), the upload storage's connection over them when
     * same_keys is on.
     *
     * @return array<string, mixed>
     */
    public static function details(string $driver, ?bool $sameKeys = null): array
    {
        $own = array_filter((array) Settings::get("assets.{$driver}", []), fn ($value) => $value !== null && $value !== '');
        if (! ($sameKeys ?? self::sameKeys())) {
            return $own;
        }
        $shared = array_intersect_key(FileStorage::details($driver), array_flip(self::SHARED));

        return array_merge($own, array_filter($shared, fn ($value) => $value !== null && $value !== ''));
    }

    /** A storage's filesystem (the active one by default). */
    public static function disk(?string $driver = null): FilesystemAdapter
    {
        $driver ??= self::active();

        return self::$disks[$driver] ??= Storage::build(self::config($driver));
    }

    /**
     * The filesystem config for a storage (its details, or the given ones to test them before they're saved).
     *
     * @param  array<string, mixed>|null  $details
     * @return array<string, mixed>
     */
    public static function config(string $driver, ?array $details = null): array
    {
        if ($driver === 'local') {
            return ['driver' => 'local', 'root' => storage_path('app/assets'), 'throw' => true];
        }

        return FileStorage::config($driver, $details ?? self::details($driver));
    }

    /** The public address of a file kept in a bucket; null on this server (the app sends those itself). */
    public static function url(string $driver, string $path): ?string
    {
        $base = $driver === 'local' ? null : self::publicUrl();

        return $base ? $base.'/'.ltrim($path, '/') : null;
    }

    /** Forgets the filesystems made, after the settings change. */
    public static function forget(): void
    {
        if (! self::$faked) {
            self::$disks = [];
        }
    }

    /** Tests only: every storage becomes a fake disk, and test() answers with the given callback (null: it works). */
    public static function fake(?Closure $tester = null): void
    {
        foreach (self::DRIVERS as $driver) {
            self::$disks[$driver] = Storage::fake("assets-{$driver}");
        }
        self::$tester = $tester;
        self::$faked = true;
    }

    /**
     * Checks a storage works for public assets: writes a small file, fetches it from the public address with no
     * signing, compares it and deletes it. Null when it works, or exactly what went wrong.
     *
     * @param  array<string, mixed>  $details
     */
    public static function test(string $driver, array $details, ?string $publicUrl): ?string
    {
        if (self::$tester) {
            return (self::$tester)($driver, $details, $publicUrl);
        }
        if ($driver === 'local') {
            return null;
        }

        $path = '.surveyr-check-'.Str::random(12).'.txt';
        $body = 'surveyr public check '.Str::random(16);
        try {
            // faked (tests): the fake disk is written, the public address still fetched (Http::fake)
            $disk = self::$faked ? self::$disks[$driver] : Storage::build(FileStorage::config($driver, $details));
            $disk->put($path, $body);
        } catch (Throwable $exception) {
            return __('Couldn\'t write to the bucket: :reason', ['reason' => FileStorage::reason($exception)]);
        }

        try {
            return self::fetchProblem(rtrim((string) $publicUrl, '/').'/'.$path, $body);
        } finally {
            try {
                $disk->delete($path);
            } catch (Throwable) {
                // the check file is tiny; a failed clean-up doesn't change the answer
            }
        }
    }

    /** What's wrong with fetching the check file from its public address, or null when it came back as written. */
    private static function fetchProblem(string $url, string $body): ?string
    {
        try {
            $response = Http::timeout(10)->withoutRedirecting()->get($url);
        } catch (ConnectionException $exception) {
            return __('The file was uploaded, but the public address didn\'t answer (:reason). Check the address, its DNS and that it\'s reachable from the internet.', [
                'reason' => Str::limit(preg_replace('/\s+/', ' ', $exception->getMessage()), 160),
            ]);
        }

        return match (true) {
            $response->successful() && $response->body() === $body => null,
            $response->successful() => __('The public address answered, but with something else than the file uploaded: check it points at this bucket (and its root, not a folder).'),
            in_array($response->status(), [401, 403], true) => __('The file was uploaded, but its public address refused it (:status): the bucket isn\'t public. In R2, turn on public access (r2.dev) or connect a domain; in S3, allow public reads with a bucket policy.', ['status' => $response->status()]),
            $response->status() === 404 => __('The file was uploaded, but the public address returned 404: it doesn\'t point at this bucket. Check the bucket name and the address.'),
            $response->redirect() => __('The public address redirects (:status) instead of serving the file: use the final address.', ['status' => $response->status()]),
            default => __('The file was uploaded, but the public address returned :status.', ['status' => $response->status()]),
        };
    }
}
