<?php

namespace App\Support\Api;

use Carbon\CarbonImmutable;

/**
 * Lifetimes
 *
 * How long a new API token lasts, as the token forms offer it: so many days, or until it's revoked.
 */
class Lifetimes
{
    /** Until it's revoked. */
    const NEVER = 'never';

    /** The default choice. */
    const DEFAULT = '90';

    /**
     * The choices, by value.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            '30' => __('30 days'),
            '90' => __('90 days'),
            '365' => __('1 year'),
            self::NEVER => __('No expiry'),
        ];
    }

    /** When a token made now with the chosen lifetime expires; null for never. */
    public static function expiresAt(string $choice): ?CarbonImmutable
    {
        return $choice === self::NEVER ? null : CarbonImmutable::now()->addDays((int) $choice);
    }
}
