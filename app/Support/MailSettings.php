<?php

namespace App\Support;

use Closure;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * MailSettings
 *
 * How the install sends email, as an admin sets it in Admin › Settings › Notifications (the settings table, the password
 * encrypted), over the .env's MAIL_* values until one is saved: an SMTP server, or not sending at all (each email
 * written to the log instead). Applied to the mail config as the app boots and before each queued job, so a worker
 * picks up a change without restarting.
 *   MailSettings::apply()                       puts the saved settings in the mail config
 *   MailSettings::test($details, $to)           sends a test email with these details; null, or what went wrong
 */
class MailSettings
{
    /** How email goes out. */
    const DRIVERS = ['smtp', 'log'];

    /** An SMTP connection's security. */
    const ENCRYPTIONS = ['tls', 'ssl', 'none'];

    /** Seconds an SMTP server has to answer. */
    const TIMEOUT = 15;

    /** @var (Closure(array, string): ?string)|null stands in for sending, in tests */
    private static ?Closure $tester = null;

    /** Whether an admin has saved how email goes out (else the .env's MAIL_* values stand). */
    public static function saved(): bool
    {
        return in_array(Settings::get('mail.driver'), self::DRIVERS, true);
    }

    /** How email goes out now: the saved driver, or the .env's when it's one of ours. */
    public static function driver(): string
    {
        $driver = self::saved() ? Settings::get('mail.driver') : config('mail.default');

        return in_array($driver, self::DRIVERS, true) ? $driver : 'smtp';
    }

    /**
     * The saved details, or the .env's: host, port, encryption, username, password, from address and name.
     *
     * @return array{host: ?string, port: ?int, encryption: string, username: ?string, password: ?string, from_address: ?string, from_name: ?string}
     */
    public static function details(): array
    {
        if (self::saved()) {
            return [...self::defaults(), ...array_filter((array) Settings::get('mail.smtp', []), fn ($value) => $value !== null)];
        }

        return self::defaults();
    }

    /** Puts the saved settings in the mail config, and drops mailers already made with the old ones. */
    public static function apply(): void
    {
        if (! self::saved()) {
            return;
        }

        $details = self::details();
        config([
            'mail.default' => self::driver(),
            'mail.mailers.smtp' => self::smtpConfig($details),
            'mail.from.address' => $details['from_address'],
            'mail.from.name' => $details['from_name'] ?: config('app.name'),
        ]);
        if (app()->resolved('mail.manager')) {
            app('mail.manager')->forgetMailers();
        }
    }

    /**
     * Sends a test email to $to with these details, without saving them. Null when it was accepted, or what went
     * wrong (the server's own words).
     *
     * @param  array<string, mixed>  $details
     */
    public static function test(array $details, string $to): ?string
    {
        if (self::$tester) {
            return (self::$tester)($details, $to);
        }

        try {
            Mail::build(self::smtpConfig($details))->raw(
                __('This is a test email from :app. Email from the app reaches you.', ['app' => config('app.name')]),
                fn (Message $message) => $message->to($to)->from($details['from_address'], $details['from_name'] ?: null)->subject(__('Test email from :app', ['app' => config('app.name')])),
            );

            return null;
        } catch (Throwable $exception) {
            return Str::limit(preg_replace('/\s+/', ' ', trim($exception->getMessage())) ?: class_basename($exception), 300);
        }
    }

    /** In tests: stand in for sending (null means it worked; a string, what went wrong). */
    public static function fake(?Closure $tester = null): void
    {
        self::$tester = $tester ?? fn () => null;
    }

    /**
     * The SMTP mailer config for these details: an implicit TLS connection (ssl), STARTTLS required (tls), or none.
     *
     * @param  array<string, mixed>  $details
     * @return array<string, mixed>
     */
    private static function smtpConfig(array $details): array
    {
        $encryption = $details['encryption'] ?? 'tls';

        return array_filter([
            'transport' => 'smtp',
            'scheme' => $encryption === 'ssl' ? 'smtps' : 'smtp',
            'host' => $details['host'] ?? null,
            'port' => isset($details['port']) ? (int) $details['port'] : null,
            'username' => ($details['username'] ?? null) ?: null,
            'password' => ($details['password'] ?? null) ?: null,
            'timeout' => self::TIMEOUT,
            'require_tls' => $encryption === 'tls' ? true : null,
            'auto_tls' => $encryption === 'none' ? false : null,
            'local_domain' => parse_url((string) config('app.url'), PHP_URL_HOST) ?: null,
        ], fn ($value) => $value !== null);
    }

    /**
     * The .env's mail details.
     *
     * @return array{host: ?string, port: ?int, encryption: string, username: ?string, password: ?string, from_address: ?string, from_name: ?string}
     */
    private static function defaults(): array
    {
        $smtp = config('mail.mailers.smtp', []);
        $port = isset($smtp['port']) ? (int) $smtp['port'] : null;

        return [
            'host' => $smtp['host'] ?? null,
            'port' => $port,
            'encryption' => ($smtp['scheme'] ?? null) === 'smtps' || $port === 465 ? 'ssl' : 'tls',
            'username' => $smtp['username'] ?? null,
            'password' => $smtp['password'] ?? null,
            'from_address' => config('mail.from.address'),
            'from_name' => config('mail.from.name'),
        ];
    }
}
