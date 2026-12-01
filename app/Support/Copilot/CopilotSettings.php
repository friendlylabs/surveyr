<?php

namespace App\Support\Copilot;

use App\Support\Settings;
use Closure;

/**
 * CopilotSettings
 *
 * The AI model the install's Copilot features use, as an admin sets it in Admin › Settings › Copilot (the settings table,
 * the key encrypted): any service that speaks the OpenAI chat-completions format, at its address, with a model and a
 * key, and which features are on. The Creator assistant (the form builder's chat) is the only feature so far.
 *   CopilotSettings::details()             address, model and key
 *   CopilotSettings::enabled('creator')    whether a feature is on and the model is set up
 */
class CopilotSettings
{
    /** The address used until one is saved. */
    const DEFAULT_URL = 'https://api.openai.com/v1';

    /** The features an admin turns on or off, each with its settings key. */
    const FEATURES = ['creator'];

    /**
     * The saved address, model and key.
     *
     * @return array{url: string, model: ?string, key: ?string}
     */
    public static function details(): array
    {
        return [
            'url' => rtrim((string) (Settings::get('copilot.url') ?: self::DEFAULT_URL), '/'),
            'model' => Settings::get('copilot.model'),
            'key' => Settings::get('copilot.key'),
        ];
    }

    /** Whether a model is set up: an address and a model (a key is optional, as some local services take none). */
    public static function configured(): bool
    {
        return filled(self::details()['model']);
    }

    /** Whether a feature is turned on and a model is set up for it. */
    public static function enabled(string $feature): bool
    {
        return self::configured() && in_array($feature, (array) Settings::get('copilot.features', []), true);
    }

    /**
     * The features turned on, whether or not a model is set up.
     *
     * @return list<string>
     */
    public static function features(): array
    {
        return array_values(array_intersect(self::FEATURES, (array) Settings::get('copilot.features', [])));
    }

    /**
     * Checks that the service answers with these details: a one-word chat completion. Null when it did, or what went
     * wrong (the service's own words).
     *
     * @param  array{url: string, model: ?string, key: ?string}  $details
     */
    public static function test(array $details): ?string
    {
        if (self::$tester) {
            return (self::$tester)($details);
        }

        $result = (new ChatClient($details))->complete([['role' => 'user', 'content' => 'Reply with the word OK.']], [], 5);

        return $result['error'] ?? null;
    }

    /** @var (Closure(array): ?string)|null stands in for the check, in tests */
    private static ?Closure $tester = null;

    /** In tests: stand in for the check (null means it worked; a string, what went wrong). */
    public static function fake(?Closure $tester = null): void
    {
        self::$tester = $tester ?? fn () => null;
    }
}
