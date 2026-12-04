<?php

namespace App\Support\Reports;

use Illuminate\Support\HtmlString;

/**
 * RichText
 *
 * A section's text as stored (reports.draft / content: body), a small Markdown subset the editor writes
 * (resources/js/reports/richtext.js) and this reads; nothing else is markup, so plain text reads as before:
 *
 *   blocks:  paragraphs split by blank lines (a single line break kept), a block whose every line starts "- " a
 *            bulleted list, one whose every line starts "1. " a numbered list
 *   inline:  **bold**, _italic_, ++underline++, ~~strikethrough~~, [text](https://…) (http, https or mailto only;
 *            opens in a new tab), a backslash keeping the character after it literal, and `query:{…}` tokens
 *            (Queries), whole, which formatting can wrap
 *
 * A mark opens before a non-space and closes after one (an underscore only between non-letters too, so snake_case
 * stays as typed); one left open is text. Everything is escaped: no HTML the author typed reaches the page.
 */
class RichText
{
    /** The marks and the element each stands for. */
    const MARKS = ['**' => 'strong', '++' => 'u', '~~' => 's', '_' => 'em'];

    /** Characters a backslash keeps literal. */
    const ESCAPABLE = '\\*_+~[]()-.#';

    /** Link addresses allowed. */
    const URL = '/^(https?:\/\/|mailto:)[^\s<>"]+$/i';

    /**
     * The text's blocks: their kind, and their lines (a paragraph's lines, or a list's items without their markers).
     *
     * @return list<array{type: 'p'|'ul'|'ol', lines: list<string>, start?: int}>
     */
    public static function blocks(string $body): array
    {
        $blocks = [];
        foreach (preg_split('/\n[ \t]*\n/', str_replace("\r\n", "\n", trim($body))) ?: [] as $block) {
            $block = trim($block, "\n");
            if (trim($block) === '') {
                continue;
            }
            $lines = explode("\n", $block);
            if (self::every($lines, '/^[-*] +\S/')) {
                $blocks[] = ['type' => 'ul', 'lines' => array_map(fn (string $line) => preg_replace('/^[-*] +/', '', $line), $lines)];
            } elseif (self::every($lines, '/^\d{1,3}[.)] +\S/')) {
                $blocks[] = ['type' => 'ol', 'lines' => array_map(fn (string $line) => preg_replace('/^\d{1,3}[.)] +/', '', $line), $lines), 'start' => (int) $lines[0]];
            } else {
                $blocks[] = ['type' => 'p', 'lines' => $lines];
            }
        }

        return $blocks;
    }

    /**
     * The text as HTML: each paragraph a <p class="pc-report-text">, each list a <ul> / <ol> of the same class, the
     * tokens [data-report-query] spans holding the saved answer (or a dash) when answers are given, otherwise "…" for
     * resources/js/reports/index.js to fill in. In the editor ($editing) a token can't be typed into.
     *
     * @param  array<string, string>|null  $answers
     */
    public static function html(string $body, ?array $answers, bool $editing = false): HtmlString
    {
        $html = '';
        foreach (self::blocks($body) as $block) {
            if ($block['type'] === 'p') {
                $html .= '<p class="pc-report-text">'.self::inline(implode("\n", $block['lines']), $answers, $editing).'</p>';

                continue;
            }
            $start = ($block['start'] ?? 1) !== 1 ? ' start="'.$block['start'].'"' : '';
            $items = implode('', array_map(fn (string $line) => '<li>'.self::inline($line, $answers, $editing).'</li>', $block['lines']));
            $html .= '<'.$block['type'].' class="pc-report-text pc-report-list"'.$start.'>'.$items.'</'.$block['type'].'>';
        }

        return new HtmlString($html);
    }

    /** One line or paragraph's inline marks, links and tokens as HTML. */
    public static function inline(string $text, ?array $answers = null, bool $editing = false): string
    {
        return self::render(self::tree(self::lex($text)), $answers, $editing);
    }

    /**
     * The text in tokens: plain text, whole query tokens, marks (with whether they can open or close where they
     * stand), a link's opening bracket, and its closing bracket with the address after it.
     *
     * @return list<array{kind: string, value: string, open?: bool, close?: bool, url?: string}>
     */
    private static function lex(string $text): array
    {
        $tokens = [];
        $buffer = '';
        $flush = function () use (&$tokens, &$buffer) {
            if ($buffer !== '') {
                $tokens[] = ['kind' => 'text', 'value' => $buffer];
                $buffer = '';
            }
        };
        $offset = 0;
        foreach (Queries::pieces($text) as $piece) {
            if (isset($piece['query'])) {
                $flush();
                $tokens[] = ['kind' => 'query', 'value' => $piece['query']];
                $offset += strlen($piece['text']);

                continue;
            }
            $part = $piece['text'];
            $length = strlen($part);
            for ($i = 0; $i < $length; $i++) {
                $char = $part[$i];
                $at = $offset + $i;
                if ($char === '\\' && $i + 1 < $length && str_contains(self::ESCAPABLE, $part[$i + 1])) {
                    $buffer .= $part[++$i];

                    continue;
                }
                $mark = in_array(substr($part, $i, 2), ['**', '++', '~~'], true) ? substr($part, $i, 2) : ($char === '_' ? '_' : null);
                if ($mark !== null) {
                    $before = $at > 0 ? $text[$at - 1] : ' ';
                    $after = $at + strlen($mark) < strlen($text) ? $text[$at + strlen($mark)] : ' ';
                    $open = ! ctype_space($after);
                    $close = ! ctype_space($before);
                    if ($mark === '_') {
                        $open = $open && ! ctype_alnum($before);
                        $close = $close && ! ctype_alnum($after);
                    }
                    $flush();
                    $tokens[] = ['kind' => 'mark', 'value' => $mark, 'open' => $open, 'close' => $close];
                    $i += strlen($mark) - 1;

                    continue;
                }
                if ($char === '[') {
                    $flush();
                    $tokens[] = ['kind' => 'open', 'value' => '['];

                    continue;
                }
                if ($char === ']' && preg_match('/^\]\(([^\s()]+)\)/', substr($part, $i), $match) && preg_match(self::URL, $match[1])) {
                    $flush();
                    $tokens[] = ['kind' => 'close', 'value' => $match[0], 'url' => $match[1]];
                    $i += strlen($match[0]) - 1;

                    continue;
                }
                $buffer .= $char;
            }
            $offset += $length;
        }
        $flush();

        return $tokens;
    }

    /**
     * The tokens as a tree: a mark closing one left open (the nearest of its kind) wraps what's between them, a link's
     * closing bracket wraps back to its opening one; whatever is left open is text.
     *
     * @param  list<array<string, mixed>>  $tokens
     * @return list<array<string, mixed>>
     */
    private static function tree(array $tokens): array
    {
        $out = [];
        $open = [];
        $literal = fn (array $node) => ($node['kind'] ?? '') === 'pending' ? ['kind' => 'text', 'value' => $node['value']] : $node;
        $wrap = function (int $level, array $node) use (&$out, &$open, $literal) {
            $index = $open[$level]['index'];
            $children = array_map($literal, array_slice($out, $index + 1));
            $out = array_slice($out, 0, $index);
            $open = array_slice($open, 0, $level);
            $out[] = [...$node, 'children' => $children];
        };

        foreach ($tokens as $token) {
            if ($token['kind'] === 'mark') {
                $level = null;
                for ($k = count($open) - 1; $token['close'] && $k >= 0; $k--) {
                    if ($open[$k]['value'] === $token['value']) {
                        $level = $k;
                        break;
                    }
                }
                if ($level !== null && $level >= 0 && count($out) - 1 > $open[$level]['index']) {
                    $wrap($level, ['kind' => 'element', 'tag' => self::MARKS[$token['value']]]);
                } elseif ($token['open']) {
                    $open[] = ['value' => $token['value'], 'index' => count($out)];
                    $out[] = ['kind' => 'pending', 'value' => $token['value']];
                } else {
                    $out[] = ['kind' => 'text', 'value' => $token['value']];
                }
            } elseif ($token['kind'] === 'open') {
                $open[] = ['value' => '[', 'index' => count($out)];
                $out[] = ['kind' => 'pending', 'value' => '['];
            } elseif ($token['kind'] === 'close') {
                $level = null;
                for ($k = count($open) - 1; $k >= 0; $k--) {
                    if ($open[$k]['value'] === '[') {
                        $level = $k;
                        break;
                    }
                }
                if ($level !== null) {
                    $wrap($level, ['kind' => 'link', 'url' => $token['url']]);
                } else {
                    $out[] = ['kind' => 'text', 'value' => $token['value']];
                }
            } else {
                $out[] = $token;
            }
        }

        return array_map($literal, $out);
    }

    /**
     * The tree as HTML.
     *
     * @param  list<array<string, mixed>>  $nodes
     * @param  array<string, string>|null  $answers
     */
    private static function render(array $nodes, ?array $answers, bool $editing): string
    {
        $html = '';
        foreach ($nodes as $node) {
            $html .= match ($node['kind']) {
                'text' => nl2br(e($node['value']), false),
                'query' => '<span class="pc-report-query" data-report-query="'.e($node['value']).'"'.($editing ? ' contenteditable="false"' : '').'>'
                    .e($answers === null ? '…' : ($answers[$node['value']] ?? '—')).'</span>',
                'element' => '<'.$node['tag'].'>'.self::render($node['children'], $answers, $editing).'</'.$node['tag'].'>',
                'link' => '<a href="'.e($node['url']).'" target="_blank" rel="noopener noreferrer nofollow">'.self::render($node['children'], $answers, $editing).'</a>',
                default => '',
            };
        }

        return $html;
    }

    /**
     * Whether every line matches.
     *
     * @param  list<string>  $lines
     */
    private static function every(array $lines, string $pattern): bool
    {
        foreach ($lines as $line) {
            if (! preg_match($pattern, $line)) {
                return false;
            }
        }

        return true;
    }
}
