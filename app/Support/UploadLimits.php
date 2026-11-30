<?php

namespace App\Support;

/**
 * UploadLimits
 *
 * What respondents and the builder may upload (Admin › Settings › Storage › Limits; Settings, with defaults here): the
 * largest file a respondent sends, the kinds of file they may send (groups of extensions, plus the install's own), and
 * the largest image a form may hold. Types that could run in a browser or on a computer are never allowed, whatever is
 * set; signatures (PNG) and recordings (WebM, Ogg, M4A) are always accepted, so those questions keep working.
 *
 *   UploadLimits::extensions(); // ['jpg', 'png', ..., 'webm']
 */
class UploadLimits
{
    /** The largest file a respondent sends, by default, in kilobytes (50 MB). */
    const DEFAULT_MAX_KB = 51200;

    /** The largest image in a form, by default, in kilobytes (4 MB). */
    const DEFAULT_ASSET_MAX_KB = 4096;

    /** The most either limit can be set to, in kilobytes (2 GB). */
    const CEILING_KB = 2097152;

    /** Kinds of file, by key: [label, extensions]. */
    const GROUPS = [
        'images' => ['Images', ['jpg', 'jpeg', 'png', 'gif', 'webp', 'heic', 'heif', 'bmp', 'tif', 'tiff']],
        'documents' => ['Documents', ['pdf', 'doc', 'docx', 'odt', 'rtf', 'txt']],
        'spreadsheets' => ['Spreadsheets', ['xls', 'xlsx', 'ods', 'csv']],
        'presentations' => ['Presentations', ['ppt', 'pptx', 'odp']],
        'audio' => ['Audio', ['mp3', 'm4a', 'aac', 'wav', 'ogg', 'oga', 'opus', 'flac', 'amr', 'webm']],
        'video' => ['Video', ['mp4', 'mov', 'm4v', 'webm', 'mkv', 'avi', '3gp']],
        'archives' => ['Archives', ['zip']],
    ];

    /** The kinds allowed until an admin changes them. */
    const DEFAULT_GROUPS = ['images', 'documents', 'spreadsheets', 'presentations', 'audio', 'video'];

    /** Always accepted: signature pads' drawings and the Microphone question's recordings. */
    const ALWAYS = ['png', 'webm', 'ogg', 'm4a'];

    /** Never accepted: types a browser or a computer could run. */
    const BLOCKED = [
        'exe', 'msi', 'bat', 'cmd', 'com', 'scr', 'pif', 'vbs', 'vbe', 'wsf', 'wsh', 'hta', 'ps1', 'psm1', 'sh', 'bash', 'zsh',
        'jar', 'dll', 'so', 'dylib', 'app', 'dmg', 'pkg', 'apk', 'deb', 'rpm', 'lnk', 'reg', 'cpl', 'msc',
        'js', 'mjs', 'cjs', 'html', 'htm', 'xhtml', 'shtml', 'svg', 'svgz', 'xml', 'xsl', 'php', 'phtml', 'phar', 'py', 'pl', 'rb', 'cgi', 'asp', 'aspx', 'jsp',
    ];

    /** The largest file a respondent sends, in kilobytes. */
    public static function maxKb(): int
    {
        return self::kilobytes(Settings::get('uploads.max_kb'), self::DEFAULT_MAX_KB);
    }

    /** The largest image in a form, in kilobytes. */
    public static function assetMaxKb(): int
    {
        return self::kilobytes(Settings::get('uploads.asset_max_kb'), self::DEFAULT_ASSET_MAX_KB);
    }

    /** @return list<string> the kinds of file allowed */
    public static function groups(): array
    {
        $groups = Settings::get('uploads.groups');

        return is_array($groups) ? array_values(array_intersect(array_keys(self::GROUPS), $groups)) : self::DEFAULT_GROUPS;
    }

    /** @return list<string> the install's own extensions, besides the kinds */
    public static function extra(): array
    {
        $extra = Settings::get('uploads.extensions');

        return is_array($extra) ? self::clean($extra) : [];
    }

    /** @return list<string> every extension a respondent may send */
    public static function extensions(): array
    {
        $extensions = array_merge(self::ALWAYS, self::extra(), ...array_map(fn (string $group) => self::GROUPS[$group][1], self::groups()));

        return array_values(array_unique(array_diff($extensions, self::BLOCKED)));
    }

    /**
     * Extensions typed by an admin, tidied: lower case, without dots, no blocked ones, no repeats.
     *
     * @param  iterable<mixed>|string  $extensions  a list, or text separated by commas or spaces
     * @return list<string>
     */
    public static function clean(iterable|string $extensions): array
    {
        $items = is_string($extensions) ? preg_split('/[\s,;]+/', $extensions) : (array) $extensions;
        $clean = [];
        foreach ($items as $item) {
            $extension = strtolower(ltrim(trim((string) $item), '.'));
            if (preg_match('/^[a-z0-9]{1,10}$/', $extension) && ! in_array($extension, self::BLOCKED, true)) {
                $clean[] = $extension;
            }
        }

        return array_values(array_unique($clean));
    }

    /** What a page's file questions need: the accept list for the file picker and the largest file, in bytes. */
    public static function client(): array
    {
        return ['accept' => implode(',', array_map(fn (string $extension) => '.'.$extension, self::extensions())), 'maxBytes' => self::maxKb() * 1024];
    }

    private static function kilobytes(mixed $value, int $default): int
    {
        return is_numeric($value) && (int) $value > 0 ? min((int) $value, self::CEILING_KB) : $default;
    }
}
