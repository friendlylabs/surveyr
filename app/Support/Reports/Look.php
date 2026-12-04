<?php

namespace App\Support\Reports;

use App\Models\Report;
use App\Support\FormTheme;
use Illuminate\Validation\Rule;

/**
 * Look
 *
 * A report's PDF design, as stored in reports.look: its accent (one of the form builder's palettes, or a custom colour)
 * and its cover pattern: one of the generative styles (resources/js/reports/pdf/patterns.js, whose list this one must
 * match) drawn from a seed, so each report gets its own variation, and whether a faint corner of it shows on the other
 * pages. It's saved as it's picked, not with Publish, and only the downloaded PDF uses it.
 */
class Look
{
    /** The generative cover patterns, and none (Blank, in the Design panel). */
    const PATTERNS = ['contours', 'flow', 'tiles', 'circles', 'blocks', 'halftone', 'strata', 'rings', 'mosaic', 'constellation', 'none'];

    /** What a report starts with: the app's own green and contour lines, on every page. */
    const DEFAULTS = ['palette' => 'surveyr', 'color' => null, 'pattern' => 'contours', 'pages' => true];

    /**
     * The largest seed: 31 bits, so a seed is an integer on 32-bit PHP too 
     * patterns.js seeds a 32-bit generator, which takes these as they are.
     * 
     *  - Unlikely to be a problem on actual production installs, kept here for the sake of Wasmer's 32-bit PHP.
     *  - The generator is seeded with a 32-bit integer, but the top bit is ignored,
     *  - so a seed of 2^31 - 1 is the same as one of 2^31 + 1. 
     *  - The generator's output is still a full 32 bits, so the patterns are still varied.
     */
    const MAX_SEED = 2147483647;

    /**
     * Validation rules for the choices; a custom accent needs its colour.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'palette' => ['required', Rule::in(FormTheme::PALETTES)],
            'color' => ['nullable', 'required_if:palette,custom', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'pattern' => ['required', Rule::in(self::PATTERNS)],
            'seed' => ['nullable', 'integer', 'min:0', 'max:'.self::MAX_SEED],
            'pages' => ['required', 'boolean'],
        ];
    }

    /**
     * The report's look, complete: what's stored where it's usable, the defaults elsewhere, and a seed taken from the
     * report's hash until one is shuffled, so a new report already has a pattern of its own.
     *
     * @return array{palette: string, color: ?string, pattern: string, seed: int, pages: bool}
     */
    public static function of(Report $report): array
    {
        $look = is_array($report->look) ? $report->look : [];
        $custom = ($look['palette'] ?? null) === 'custom' && preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($look['color'] ?? ''));
        $palette = in_array($look['palette'] ?? null, FormTheme::PALETTES, true) && ($look['palette'] !== 'custom' || $custom) ? $look['palette'] : self::DEFAULTS['palette'];
        $seed = $look['seed'] ?? null;

        return [
            'palette' => $palette,
            'color' => $custom ? strtolower($look['color']) : null,
            'pattern' => in_array($look['pattern'] ?? null, self::PATTERNS, true) ? $look['pattern'] : self::DEFAULTS['pattern'],
            'seed' => is_int($seed) && $seed >= 0 && $seed <= self::MAX_SEED ? $seed : self::seedFrom($report->hash),
            'pages' => is_bool($look['pages'] ?? null) ? $look['pages'] : self::DEFAULTS['pages'],
        ];
    }

    /**
     * The look from validated choices, ready to store.
     *
     * @param  array<string, mixed>  $data
     * @return array{palette: string, color: ?string, pattern: string, seed: ?int, pages: bool}
     */
    public static function fromInput(array $data): array
    {
        return [
            'palette' => $data['palette'],
            'color' => $data['palette'] === 'custom' ? strtolower($data['color']) : null,
            'pattern' => $data['pattern'],
            'seed' => isset($data['seed']) ? (int) $data['seed'] : null,
            'pages' => (bool) $data['pages'],
        ];
    }

    /**
     * A report's own seed: the first eight hex characters of its hash, less their top bit (MAX_SEED). Worked out in two
     * parts, since hexdec() of all eight gives a float on 32-bit PHP once that bit is set.
     */
    public static function seedFrom(?string $hash): int
    {
        if (! preg_match('/^[0-9a-f]{8}/', (string) $hash)) {
            return 0;
        }

        return ((hexdec($hash[0]) & 0x7) << 28) | hexdec(substr($hash, 1, 7));
    }
}
