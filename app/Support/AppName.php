<?php

namespace App\Support;

/**
 * AppName
 *
 * The install's name, as pages, emails and the API docs show it: what an admin saved in Admin › Settings › General,
 * over the .env's APP_NAME. Applied as the app boots and before each queued job; email's from name follows it while
 * that's still the .env's name.
 *   AppName::apply()      puts the saved name in config('app.name')
 *   AppName::default()    the .env's name, which an empty field goes back to
 */
class AppName
{
    /** Longest name. */
    const MAX = 60;

    /** The .env's name, as the config had it before any saved name. */
    private static ?string $default = null;

    /** The .env's name. */
    public static function default(): string
    {
        return self::$default ??= (string) config('app.name');
    }

    /** The saved name, or null when the .env's stands. */
    public static function saved(): ?string
    {
        $name = Settings::get('app.name');

        return is_string($name) && trim($name) !== '' ? $name : null;
    }

    /** Puts the saved name (or the .env's again) in the config; email's from name follows while it's the .env's. */
    public static function apply(): void
    {
        $default = self::default();
        $name = self::saved() ?? $default;
        $fromName = config('mail.from.name');

        config(['app.name' => $name]);
        if ($fromName === $default || $fromName === null) {
            config(['mail.from.name' => $name]);
        }
    }
}
