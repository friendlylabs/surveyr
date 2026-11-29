<?php

namespace App\Support\Reports;

/**
 * Document
 *
 * A report's document, as stored in reports.draft and reports.content:
 *
 *   {sections: [{id, title, body, charts: [{id, form, kind, title, rules}]}]}
 *
 * A section has a title, its text (body: paragraphs split by blank lines, where `query:{…}` tokens are answered by
 * SurveyQL; App\Support\Reports\Queries) and its charts, beside the text when there's one, under it when there are
 * more: each one a Visualize chart (kind and rules as App\Support\Analytics\ChartRules cleans them) of one of the
 * report's forms (form: the form's hash). normalise() completes anything stored; what's posted is cleaned
 * against the forms by ReportEditorController.
 */
class Document
{
    /** Most sections a report has. */
    const MAX_SECTIONS = 60;

    /** Most charts a section holds. */
    const MAX_CHARTS = 24;

    /** Longest section title, and longest text. */
    const TITLE_MAX = 160;

    const BODY_MAX = 20000;

    /** A new id for a section or chart: 8 hex characters, unique within the report. */
    public static function id(): string
    {
        return bin2hex(random_bytes(4));
    }

    /**
     * The document complete and well formed: unknown keys dropped, ids filled in, limits applied.
     *
     * @return array{sections: list<array{id: string, title: string, body: string, charts: list<array{id: string, form: string, kind: string, title: string, rules: array<string, mixed>}>}>}
     */
    public static function normalise(mixed $raw): array
    {
        $sections = [];
        $seen = [];
        foreach (array_slice(is_array($raw['sections'] ?? null) ? $raw['sections'] : [], 0, self::MAX_SECTIONS) as $section) {
            if (! is_array($section)) {
                continue;
            }
            $charts = [];
            foreach (array_slice(is_array($section['charts'] ?? null) ? $section['charts'] : [], 0, self::MAX_CHARTS) as $chart) {
                if (! is_array($chart) || ! is_string($chart['form'] ?? null) || ! is_array($chart['rules'] ?? null)) {
                    continue;
                }
                $charts[] = [
                    'id' => self::uniqueId($chart['id'] ?? null, $seen),
                    'form' => $chart['form'],
                    'kind' => ($chart['kind'] ?? null) === 'grouped' ? 'grouped' : 'question',
                    'title' => self::line($chart['title'] ?? ''),
                    'rules' => $chart['rules'],
                ];
            }
            $sections[] = [
                'id' => self::uniqueId($section['id'] ?? null, $seen),
                'title' => self::line($section['title'] ?? ''),
                'body' => mb_substr(is_string($section['body'] ?? null) ? trim(str_replace("\r\n", "\n", $section['body'])) : '', 0, self::BODY_MAX),
                'charts' => $charts,
            ];
        }

        return ['sections' => $sections];
    }

    /**
     * Whether a section has nothing to show: no title, no text, no charts (one added and never written in).
     *
     * @param  array<string, mixed>  $section
     */
    public static function isBlank(array $section): bool
    {
        return $section['title'] === '' && trim($section['body']) === '' && ! $section['charts'];
    }

    /**
     * The sections that have something to show, in order.
     *
     * @param  array{sections: list<array<string, mixed>>}  $document
     * @return list<array<string, mixed>>
     */
    public static function shown(array $document): array
    {
        return array_values(array_filter($document['sections'], fn (array $section) => ! self::isBlank($section)));
    }

    /**
     * The section with the given id, and where it is.
     *
     * @param  array{sections: list<array<string, mixed>>}  $document
     * @return array{0: int, 1: array<string, mixed>}|null
     */
    public static function find(array $document, string $id): ?array
    {
        foreach ($document['sections'] as $index => $section) {
            if ($section['id'] === $id) {
                return [$index, $section];
            }
        }

        return null;
    }

    /**
     * Where the chart with the given id is: its section's place and its own.
     *
     * @param  array{sections: list<array<string, mixed>>}  $document
     * @return array{0: int, 1: int}|null
     */
    public static function findChart(array $document, string $id): ?array
    {
        foreach ($document['sections'] as $index => $section) {
            foreach ($section['charts'] as $place => $chart) {
                if ($chart['id'] === $id) {
                    return [$index, $place];
                }
            }
        }

        return null;
    }

    /**
     * Paragraphs of a section's text: split at blank lines, single line breaks kept.
     *
     * @return list<string>
     */
    public static function paragraphs(string $body): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\n\s*\n/u', $body) ?: []), fn (string $paragraph) => $paragraph !== ''));
    }

    /**
     * The forms the document's charts use, by hash.
     *
     * @param  array{sections: list<array<string, mixed>>}  $document
     * @return list<string>
     */
    public static function formsUsed(array $document): array
    {
        return array_values(array_unique(array_merge([], ...array_map(fn (array $section) => array_column($section['charts'], 'form'), $document['sections']))));
    }

    /**
     * The named SurveyQL expressions, well formed (Queries::name() rules; the first of a name wins).
     *
     * @return list<array{name: string, svql: string}>
     */
    public static function normaliseQueries(mixed $raw): array
    {
        $queries = [];
        $taken = [];
        foreach (array_slice(is_array($raw) ? $raw : [], 0, Queries::MAX_EXPRESSIONS) as $query) {
            $name = is_array($query) && is_string($query['name'] ?? null) ? trim($query['name']) : '';
            $svql = is_array($query) && is_string($query['svql'] ?? null) ? Queries::clean($query['svql']) : '';
            if ($svql === '' || ! Queries::validName($name) || isset($taken[strtolower($name)])) {
                continue;
            }
            $taken[strtolower($name)] = true;
            $queries[] = ['name' => $name, 'svql' => $svql];
        }

        return $queries;
    }

    /** One line of text, trimmed and capped. */
    private static function line(mixed $value): string
    {
        return is_string($value) ? mb_substr(trim(preg_replace('/\s+/u', ' ', $value)), 0, self::TITLE_MAX) : '';
    }

    /**
     * The id when it's well formed and not yet used in the document, otherwise a new one.
     *
     * @param  array<string, true>  $seen
     */
    private static function uniqueId(mixed $id, array &$seen): string
    {
        if (! is_string($id) || ! preg_match('/^[a-f0-9]{8}$/', $id) || isset($seen[$id])) {
            do {
                $id = self::id();
            } while (isset($seen[$id]));
        }
        $seen[$id] = true;

        return $id;
    }
}
