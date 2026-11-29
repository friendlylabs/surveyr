<?php

namespace App\Support\Zones;

use App\Models\Zone;
use App\Models\ZoneSheet;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use JsonException;

/**
 * ZoneFeed
 *
 * A zone's data as its public link serves it, in legacy's format: {sheet name: [{column name: text or null}]}, sheets
 * in tab order, rows in sheet order, only the columns shown on the link, every value as text (as legacy's cells were,
 * so answers already given still match their choices), rows with nothing in them left out.
 * The database is the source; the feed is published as a file (storage/app/private/zones/{hash}.json, with the
 * zone's version) and read from there, rebuilt whenever it's missing or older than the zone.
 */
class ZoneFeed
{
    /** The disk the published files are on. */
    const DISK = 'local';

    /**
     * The zone's feed, from its published file when it's current, else built and published again. One request builds
     * it while others asking at the same moment wait for that file, rather than each building their own.
     *
     * @return array<string, list<array<string, ?string>>>
     */
    public static function data(Zone $zone): array
    {
        $current = self::published($zone);
        if ($current !== null) {
            return $current;
        }

        try {
            return Cache::lock("zone-feed:{$zone->hash}", 60)->block(30, fn () => self::published($zone) ?? self::publish($zone));
        } catch (LockTimeoutException) {
            return self::publish($zone);
        }
    }

    /**
     * The published file's feed, or null when it's missing, unreadable or older than the zone.
     *
     * @return array<string, list<array<string, ?string>>>|null
     */
    private static function published(Zone $zone): ?array
    {
        $disk = Storage::disk(self::DISK);
        $path = self::path($zone);
        if (! $disk->exists($path)) {
            return null;
        }

        try {
            $file = json_decode($disk->get($path), true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        return is_array($file) && ($file['version'] ?? null) === $zone->version && is_array($file['data'] ?? null) ? $file['data'] : null;
    }

    /**
     * Builds the feed from the database and writes its file (to a temporary file first, then moved into place, so a
     * reader never sees half of it).
     *
     * @return array<string, list<array<string, ?string>>>
     */
    public static function publish(Zone $zone): array
    {
        $data = self::build($zone);
        $disk = Storage::disk(self::DISK);
        $target = $disk->path(self::path($zone));
        File::ensureDirectoryExists(dirname($target));

        $temporary = $target.'.'.bin2hex(random_bytes(4)).'.tmp';
        File::put($temporary, json_encode(['version' => $zone->version, 'data' => (object) $data], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        File::move($temporary, $target);

        return $data;
    }

    /** Removes the zone's published file (the zone is deleted, or its link turned off). */
    public static function forget(Zone $zone): void
    {
        Storage::disk(self::DISK)->delete(self::path($zone));
    }

    /**
     * The feed, built from the zone's sheets and rows.
     *
     * @return array<string, list<array<string, ?string>>>
     */
    public static function build(Zone $zone): array
    {
        $data = [];
        foreach ($zone->sheets()->get() as $sheet) {
            $columns = self::columns($sheet);
            $rows = [];
            // a plain cursor, not models: 50,000 rows build in well under a second this way, against seconds as models
            $cursor = $sheet->rows()->toBase()->select('cells')->cursor();
            foreach ($cursor as $row) {
                $cells = json_decode($row->cells, true) ?: [];
                $out = [];
                $filled = false;
                foreach ($columns as $column) {
                    $value = self::text($cells[$column['key']] ?? null);
                    $filled = $filled || $value !== null;
                    $out[$column['name']] = $value;
                }
                if ($filled) {
                    $rows[] = $out;
                }
            }
            $data[$sheet->name] = $rows;
        }

        return $data;
    }

    /**
     * The columns the public link shows for a sheet, by the names forms read them by: row 1's text, or "Column
     * {index}" (as legacy named them) for one left blank there.
     *
     * @return list<array{key: string, name: string}>
     */
    public static function columns(ZoneSheet $sheet): array
    {
        $columns = [];
        foreach ($sheet->columns ?? [] as $index => $column) {
            if ($column['public'] ?? true) {
                $columns[] = ['key' => $column['key'], 'name' => ($column['name'] ?? '') !== '' ? $column['name'] : "Column {$index}"];
            }
        }

        return $columns;
    }

    /** A cell's value as the feed's text: numbers as plain digits, empty as null. */
    public static function text(mixed $value): ?string
    {
        return match (true) {
            $value === null, $value === '' => null,
            is_bool($value) => $value ? 'true' : 'false',
            is_float($value) && floor($value) === $value && abs($value) < 1e15 => (string) (int) $value,
            is_scalar($value) => (string) $value,
            default => json_encode($value, JSON_UNESCAPED_UNICODE),
        };
    }

    /** The published file's path on the disk. */
    private static function path(Zone $zone): string
    {
        return "zones/{$zone->hash}.json";
    }
}
