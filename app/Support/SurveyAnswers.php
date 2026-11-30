<?php

namespace App\Support;

use App\Models\Upload;

/**
 * SurveyAnswers
 *
 * Reads a form's questions from its SurveyJS definition and turns stored answers into short readable text, for
 * responses lists: a choice's label in place of its value, lists joined, yes / no for booleans, a file's name. Each
 * question has a kind for how its cells read in the table: rating (4/5), number, file (a count) or text.
 */
class SurveyAnswers
{
    /** Element types that hold no answer. */
    const WITHOUT_ANSWERS = ['html', 'image', 'expression'];

    /**
     * The form's questions in order, panels and pages flattened.
     *
     * @return list<array{name: string, title: string, type: string, kind: string, max: int|null, choices: array<string, string>}>
     */
    public static function questions(?array $content): array
    {
        $questions = [];
        foreach ($content['pages'] ?? [] as $page) {
            self::collect($page['elements'] ?? [], $questions);
        }

        return $questions;
    }

    /**
     * An answer as one line of text ('' when there's none).
     *
     * @param  array{type: string, choices: array<string, string>}|null  $question
     */
    public static function format(mixed $value, ?array $question = null): string
    {
        if ($value === null || $value === '' || $value === []) {
            return '';
        }

        if (is_bool($value)) {
            return $value ? __('Yes') : __('No');
        }

        if (is_array($value) && ($question['type'] ?? null) === 'geolocation') {
            return self::location($value);
        }

        if (is_array($value)) {
            // a file upload: [{name, type, content}, ...]
            if (array_is_list($value) && isset($value[0]['name']) && is_array($value[0])) {
                return implode(', ', array_column($value, 'name'));
            }
            if (array_is_list($value)) {
                return implode(', ', array_map(fn ($item) => self::format($item, $question), $value));
            }

            // a matrix or multiple text: row: answer
            return implode('; ', array_map(fn ($key, $item) => $key.': '.self::format($item, $question), array_keys($value), $value));
        }

        // a signature pad's drawing, kept in storage: never its reference
        if (is_string($value) && Upload::hashFrom($value) !== null) {
            return ($question['type'] ?? null) === 'signaturepad' ? __('Signature') : trans_choice(':count file|:count files', 1);
        }

        $text = (string) $value;

        return $question['choices'][$text] ?? $text;
    }

    /**
     * An answer as a table cell: a rating out of its maximum (4/5), a count of files, otherwise format().
     *
     * @param  array{type: string, kind: string, max: int|null, choices: array<string, string>}  $question
     */
    public static function cell(mixed $value, array $question): string
    {
        if ($value === null || $value === '' || $value === []) {
            return '';
        }

        return match ($question['kind']) {
            'rating' => is_scalar($value) && $question['max'] ? $value.'/'.$question['max'] : self::format($value, $question),
            'file' => is_array($value) ? trans_choice(':count file|:count files', count($value)) : self::format($value, $question),
            default => self::format($value, $question),
        };
    }

    /**
     * Adds the elements' questions to the list, going into panels.
     *
     * @param  list<array{name: string, title: string, type: string, kind: string, max: int|null, choices: array<string, string>}>  $questions
     */
    private static function collect(array $elements, array &$questions): void
    {
        foreach ($elements as $element) {
            $type = $element['type'] ?? '';

            // a panel's questions answer on their own; a dynamic panel is one question (a list of entries)
            if ($type === 'panel') {
                self::collect($element['elements'] ?? [], $questions);

                continue;
            }
            if (empty($element['name']) || in_array($type, self::WITHOUT_ANSWERS, true)) {
                continue;
            }

            $questions[] = [
                'name' => $element['name'],
                'title' => self::text($element['title'] ?? null) ?: $element['name'],
                'type' => $type,
                'kind' => self::kind($element),
                'max' => $type === 'rating' ? self::ratingMax($element) : null,
                'choices' => self::choices($element['rateValues'] ?? $element['choices'] ?? []),
            ];
        }
    }

    /**
     * A Geo Location answer (GeoJSON geometries) as text: a point's latitude, longitude and GPS accuracy; a circle's
     * centre and radius; a line's or shape's points with its length or area when they were measured.
     *
     * @param  array<string, mixed>  $geometry
     */
    private static function location(array $geometry): string
    {
        if (($geometry['type'] ?? null) === 'GeometryCollection') {
            return implode('; ', array_filter(array_map(
                fn ($item) => is_array($item) ? self::location($item) : '',
                is_array($geometry['geometries'] ?? null) ? $geometry['geometries'] : [],
            )));
        }

        $properties = is_array($geometry['properties'] ?? null) ? $geometry['properties'] : [];
        $coordinates = $geometry['coordinates'] ?? null;
        $point = fn ($pair) => is_array($pair) && is_numeric($pair[0] ?? null) && is_numeric($pair[1] ?? null)
            ? number_format((float) $pair[1], 6, '.', '').', '.number_format((float) $pair[0], 6, '.', '')
            : null;
        $metres = fn ($value) => is_numeric($value) ? (float) $value : null;

        switch ($geometry['type'] ?? null) {
            case 'Point':
                $at = $point($coordinates);
                if ($at === null) {
                    return '';
                }
                if (in_array($properties['shapeType'] ?? null, ['circle', 'circlemarker'], true) && $metres($properties['radius'] ?? null) !== null) {
                    return __('Circle at :point, radius :radius', ['point' => $at, 'radius' => self::metres($metres($properties['radius']))]);
                }
                $accuracy = $metres($properties['accuracy'] ?? null);

                return $accuracy === null ? $at : __(':point (±:accuracy m)', ['point' => $at, 'accuracy' => round($accuracy)]);
            case 'LineString':
                $count = is_array($coordinates) ? count($coordinates) : 0;
                $length = $metres($properties['length'] ?? null);

                return trans_choice('Line of :count point|Line of :count points', $count).($length === null ? '' : ', '.self::metres($length));
            case 'Polygon':
                $ring = is_array($coordinates[0] ?? null) ? $coordinates[0] : [];
                $count = max(0, count($ring) - 1);
                $area = $metres($properties['area'] ?? null);
                $label = ($properties['shapeType'] ?? null) === 'rectangle' ? __('Rectangle') : trans_choice('Area of :count point|Area of :count points', $count);

                return $label.($area === null ? '' : ', '.self::squareMetres($area));
            default:
                return '';
        }
    }

    /** Metres for people: 850 m, 1.24 km. */
    public static function metres(float $metres): string
    {
        return $metres < 1000 ? round($metres).' m' : number_format($metres / 1000, 2, '.', '').' km';
    }

    /** Square metres for people: 420 m², 2.35 ha, 12.40 km². */
    public static function squareMetres(float $squareMetres): string
    {
        return match (true) {
            $squareMetres < 10_000 => round($squareMetres).' m²',
            $squareMetres < 1_000_000 => number_format($squareMetres / 10_000, 2, '.', '').' ha',
            default => number_format($squareMetres / 1_000_000, 2, '.', '').' km²',
        };
    }

    /** How the question's answers read in a table: rating, number, file (uploads, signatures, recordings) or text. */
    private static function kind(array $element): string
    {
        return match (true) {
            ($element['type'] ?? '') === 'rating' => 'rating',
            in_array($element['type'] ?? '', ['file', 'signaturepad', 'microphone'], true) => 'file',
            ($element['type'] ?? '') === 'text' && in_array($element['inputType'] ?? '', ['number', 'range'], true) => 'number',
            default => 'text',
        };
    }

    /** A rating's top value: its last listed value, or rateMax / rateCount (SurveyJS's default is 5). */
    private static function ratingMax(array $element): int
    {
        if (! empty($element['rateValues'])) {
            $last = end($element['rateValues']);
            $value = is_array($last) ? ($last['value'] ?? null) : $last;

            return is_numeric($value) ? (int) $value : count($element['rateValues']);
        }

        return (int) ($element['rateMax'] ?? $element['rateCount'] ?? 5);
    }

    /**
     * A question's choices as value => label.
     *
     * @return array<string, string>
     */
    public static function choices(array $choices): array
    {
        $labels = [];
        foreach ($choices as $choice) {
            if (is_array($choice)) {
                $value = (string) ($choice['value'] ?? '');
                $labels[$value] = self::text($choice['text'] ?? null) ?: $value;
            } else {
                $labels[(string) $choice] = (string) $choice;
            }
        }

        return $labels;
    }

    /** A SurveyJS text that may be translated ({default: ..., fr: ...}): the default language's. */
    public static function text(mixed $text): string
    {
        if (is_array($text)) {
            $text = $text['default'] ?? reset($text);
        }

        return is_string($text) ? trim(strip_tags($text)) : '';
    }
}
