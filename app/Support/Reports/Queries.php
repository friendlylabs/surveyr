<?php

namespace App\Support\Reports;

use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * Queries
 *
 * A report's live numbers. Its text carries `query:{…}` tokens, each a SurveyQL query over the report's forms (by
 * their alias, e.g. `query:{households | count}`) or the name of one of its expressions (`query:{adults}`, the
 * expression itself perhaps `households | filter age >= 18`). SurveyQL runs in the reader's browser
 * (public/vendor/surveyql, resources/js/reports/index.js) over each form's filtered responses, so the numbers agree with
 * the charts beside them; only one-line answers (a value, or a table of one row) are shown. The public link has no
 * responses to run them on: it shows the answers saved when the report was published (reports.answers).
 */
class Queries
{
    /** The token's opening. */
    const PREFIX = 'query:{';

    /** Most named expressions a report has. */
    const MAX_EXPRESSIONS = 50;

    /** Longest query. */
    const MAX_LENGTH = 1000;

    /** Longest saved answer. */
    const ANSWER_MAX = 200;

    /** SurveyQL's own commands and words, which can't name a form or an expression. */
    const RESERVED = [
        'load', 'use', 'sources', 'datasets', 'union', 'join', 'rename', 'questions', 'columns', 'show', 'head',
        'sample', 'count', 'freq', 'avg', 'mean', 'sum', 'min', 'max', 'median', 'stddev', 'describe', 'summary',
        'get', 'select', 'filter', 'print', 'echo', 'save', 'export', 'draw', 'let',
        'where', 'by', 'against', 'with', 'on', 'as', 'all', 'and', 'or', 'not', 'in', 'is', 'contains', 'between',
        'true', 'false', 'null',
    ];

    /** Whether a name can name a form or an expression: an identifier that isn't a SurveyQL word. */
    public static function validName(string $name): bool
    {
        return (bool) preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,39}$/', $name) && ! in_array(strtolower($name), self::RESERVED, true);
    }

    /** A form's alias made from its title, unique among those taken. */
    public static function alias(string $title, array $taken): string
    {
        $base = Str::of(Str::ascii($title))->lower()->replaceMatches('/[^a-z0-9]+/', '_')->trim('_')->limit(24, '')->trim('_')->value() ?: 'form';
        if (ctype_digit($base[0])) {
            $base = 'f_'.$base;
        }
        if (! self::validName($base)) {
            $base .= '_form';
        }
        $taken = array_map('strtolower', $taken);
        $name = $base;
        for ($i = 2; in_array($name, $taken, true); $i++) {
            $name = $base.'_'.$i;
        }

        return $name;
    }

    /** A query as typed: control characters dropped, trimmed and capped. */
    public static function clean(string $svql): string
    {
        return mb_substr(trim(preg_replace('/[^\P{C}\n\t]/u', '', $svql) ?? ''), 0, self::MAX_LENGTH);
    }

    /**
     * Text in runs: plain text, and the `query:{…}` tokens with their query. Braces nest and quoted strings are
     * skipped; a token left open runs to the end (resources/js/reports/index.js reads them the same way).
     *
     * @return list<array{text: string, query?: string}>
     */
    public static function pieces(string $text): array
    {
        $pieces = [];
        $offset = 0;
        $length = strlen($text);
        while (($start = strpos($text, self::PREFIX, $offset)) !== false) {
            $depth = 0;
            $quote = null;
            $end = $length;
            $closed = false;
            for ($i = $start + strlen(self::PREFIX) - 1; $i < $length; $i++) {
                $char = $text[$i];
                if ($quote !== null) {
                    if ($char === '\\') {
                        $i++;
                    } elseif ($char === $quote) {
                        $quote = null;
                    }
                } elseif ($char === '"' || $char === "'") {
                    $quote = $char;
                } elseif ($char === '{') {
                    $depth++;
                } elseif ($char === '}' && --$depth === 0) {
                    $end = $i + 1;
                    $closed = true;
                    break;
                }
            }
            if ($start > $offset) {
                $pieces[] = ['text' => substr($text, $offset, $start - $offset)];
            }
            $token = substr($text, $start, $end - $start);
            $inner = substr($token, strlen(self::PREFIX), $closed ? -1 : null);
            $pieces[] = ['text' => $token, 'query' => trim($inner)];
            $offset = $end;
        }
        if ($offset < $length) {
            $pieces[] = ['text' => substr($text, $offset)];
        }

        return $pieces;
    }

    /**
     * A paragraph as HTML: its text escaped (line breaks kept), each token a [data-report-query] span holding its
     * answer: the saved one (or a dash) when answers are given, otherwise "…" for resources/js/reports/index.js to fill in.
     *
     * @param  array<string, string>|null  $answers
     */
    public static function html(string $paragraph, ?array $answers): HtmlString
    {
        $html = '';
        foreach (self::pieces($paragraph) as $piece) {
            if (! isset($piece['query'])) {
                $html .= nl2br(e($piece['text']), false);

                continue;
            }
            $answer = $answers === null ? '…' : ($answers[$piece['query']] ?? '—');
            $html .= '<span class="pc-report-query" data-report-query="'.e($piece['query']).'">'.e($answer).'</span>';
        }

        return new HtmlString($html);
    }

    /**
     * Every query a document's text asks, once each.
     *
     * @param  array{sections: list<array<string, mixed>>}  $document
     * @return list<string>
     */
    public static function asked(array $document): array
    {
        $queries = [];
        foreach ($document['sections'] as $section) {
            foreach (self::pieces($section['body']) as $piece) {
                if (isset($piece['query']) && $piece['query'] !== '') {
                    $queries[$piece['query']] = true;
                }
            }
        }

        return array_keys($queries);
    }

    /**
     * Answers posted with Publish, kept for the queries the document asks: plain one-line text, capped.
     *
     * @param  array{sections: list<array<string, mixed>>}  $document
     * @return array<string, string>
     */
    public static function keep(mixed $answers, array $document): array
    {
        $answers = is_array($answers) ? $answers : [];
        $kept = [];
        foreach (self::asked($document) as $query) {
            $answer = $answers[$query] ?? null;
            if (is_scalar($answer) && ($answer = trim(preg_replace('/\s+/u', ' ', (string) $answer))) !== '') {
                $kept[$query] = mb_substr($answer, 0, self::ANSWER_MAX);
            }
        }

        return $kept;
    }
}
