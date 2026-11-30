<?php

namespace App\Support\Api;

/**
 * Abilities
 *
 * What an API token may do (Sanctum token abilities), on top of what its owner may do: a personal token never reaches
 * past its person's access, an integration key never past its chosen forms. Checked with $request->user()->tokenCan().
 */
class Abilities
{
    /** Listing forms and reading their definitions. */
    const FORMS_READ = 'forms:read';

    /** Creating forms and changing their definition and settings. */
    const FORMS_WRITE = 'forms:write';

    /** Reading responses and their files. */
    const RESPONSES_READ = 'responses:read';

    /** Submitting responses. */
    const RESPONSES_WRITE = 'responses:write';

    /** Reading zones, their sheets and rows. */
    const ZONES_READ = 'zones:read';

    /** Adding, changing and removing zone rows. */
    const ZONES_WRITE = 'zones:write';

    /**
     * Every ability, with its name as people see it.
     *
     * @return array<string, string>
     */
    public static function all(): array
    {
        return [
            self::FORMS_READ => __('Read forms'),
            self::FORMS_WRITE => __('Create and change forms'),
            self::RESPONSES_READ => __('Read responses'),
            self::RESPONSES_WRITE => __('Submit responses'),
            self::ZONES_READ => __('Read zones'),
            self::ZONES_WRITE => __('Change zone rows'),
        ];
    }

    /**
     * The known abilities among those given, in their usual order.
     *
     * @param  array<int, mixed>  $abilities
     * @return list<string>
     */
    public static function clean(array $abilities): array
    {
        return array_values(array_intersect(array_keys(self::all()), $abilities));
    }
}
