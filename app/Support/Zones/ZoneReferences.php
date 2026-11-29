<?php

namespace App\Support\Zones;

use App\Models\Form;
use App\Models\FormZone;
use App\Models\Zone;
use Illuminate\Support\Facades\DB;

/**
 * ZoneReferences
 *
 * Which zones a form reads through their public link, kept in form_zones (FormZone) on every save of the form: each
 * choices link (choicesByUrl, wherever it sits in the form) pointing at a zone, by its hash or a legacy form's md5
 * code, on any domain (live forms still name old domains), with the sheet it asks for and the column names it reads:
 * the value and label columns, and those named in column=, sort_by= and distinct=. A zone's page reads them back
 * (usage) to warn before a rename, hide or delete breaks one of those forms.
 */
class ZoneReferences
{
    /** A zone link's path: the API route, or the old /p/ one that redirects to it. */
    const LINK_PATH = '#/(?:api|p)/zones/show/([a-f0-9]{32}|[a-f0-9]{20})/?$#i';

    /** Records the zones the form reads, in place of what was recorded before. */
    public static function index(Form $form): void
    {
        $references = self::read(is_array($form->content) ? $form->content : []);

        DB::transaction(function () use ($form, $references) {
            FormZone::query()->where('form_id', $form->id)->delete();
            foreach ($references as $reference) {
                FormZone::create(['form_id' => $form->id] + $reference);
            }
        });
    }

    /**
     * The zones a form definition reads: one entry per zone and sheet, with the columns all its links read there.
     *
     * @param  array<mixed>  $content
     * @return list<array{zone_id: int, sheet: ?string, columns: list<string>}>
     */
    public static function read(array $content): array
    {
        $links = [];
        self::collect($content, $links);

        $zones = [];
        $references = [];
        foreach ($links as $link) {
            $parsed = self::parse($link);
            if ($parsed === null) {
                continue;
            }
            $zone = $zones[$parsed['code']] ??= Zone::findByCode($parsed['code']);
            if (! $zone) {
                continue;
            }
            $key = $zone->id.'|'.$parsed['sheet'];
            $references[$key] ??= ['zone_id' => $zone->id, 'sheet' => $parsed['sheet'], 'columns' => []];
            $references[$key]['columns'] = array_values(array_unique([...$references[$key]['columns'], ...$parsed['columns']]));
        }

        return array_values($references);
    }

    /**
     * A choices link's zone code, sheet and the column names it reads, or null when it isn't a zone's link.
     *
     * @param  array<string, mixed>  $link  choicesByUrl: url, valueName, titleName
     * @return array{code: string, sheet: ?string, columns: list<string>}|null
     */
    public static function parse(array $link): ?array
    {
        $parts = parse_url(trim((string) ($link['url'] ?? '')));
        if (! is_array($parts) || ! preg_match(self::LINK_PATH, $parts['path'] ?? '', $match)) {
            return null;
        }
        parse_str($parts['query'] ?? '', $query);

        $distinct = self::name($query['distinct'] ?? null);
        $columns = [self::name($query['column'] ?? null), self::name($query['sort_by'] ?? null), $distinct];
        // unique values come back as plain text: the value and label names don't name columns then
        if ($distinct === null) {
            $columns[] = self::name($link['valueName'] ?? null);
            $columns[] = self::name($link['titleName'] ?? null);
        }

        return [
            'code' => strtolower($match[1]),
            'sheet' => self::name($query['sheet'] ?? null),
            'columns' => array_values(array_unique(array_filter($columns, fn (?string $name) => $name !== null))),
        ];
    }

    /**
     * The forms reading the zone, for its page: each form's title and page (for one in another workspace, neither),
     * the sheet it asks for and the column names it reads.
     *
     * @return list<array{form: string, url: ?string, sheet: ?string, columns: list<string>}>
     */
    public static function usage(Zone $zone): array
    {
        return FormZone::query()->where('zone_id', $zone->id)
            ->with(['form' => fn ($query) => $query->withoutGlobalScopes()->select(['id', 'hash', 'title', 'workspace_id'])])
            ->get()
            ->filter(fn (FormZone $reference) => $reference->form !== null)
            ->map(function (FormZone $reference) use ($zone) {
                $own = $reference->form->workspace_id === $zone->workspace_id;

                return [
                    'form' => $own ? $reference->form->title : __('A form in another workspace'),
                    'url' => $own ? route('forms.show', $reference->form) : null,
                    'sheet' => $reference->sheet,
                    'columns' => $reference->columns ?? [],
                ];
            })
            ->sortBy('form', SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();
    }

    /**
     * Every choices link in a form definition, wherever it sits (questions, panels, matrix columns).
     *
     * @param  list<array<string, mixed>>  $links
     */
    private static function collect(mixed $node, array &$links): void
    {
        if (! is_array($node)) {
            return;
        }
        if (is_array($node['choicesByUrl'] ?? null) && is_string($node['choicesByUrl']['url'] ?? null)) {
            $links[] = $node['choicesByUrl'];
        }
        foreach ($node as $child) {
            self::collect($child, $links);
        }
    }

    /** A sheet or column name from a link, or null for none (or a {question} placeholder the form fills in). */
    private static function name(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '' || preg_match('/^\{.+\}$/', $value)) {
            return null;
        }

        return $value;
    }
}
