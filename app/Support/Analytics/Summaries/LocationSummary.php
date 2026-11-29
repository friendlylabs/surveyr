<?php

namespace App\Support\Analytics\Summaries;

use App\Support\Analytics\Question;
use App\Support\SurveyAnswers;
use Illuminate\Support\Str;

/**
 * LocationSummary
 *
 * A Geo Location question (GeoJSON answers: a point, line, polygon, circle, or a GeometryCollection of them), for the
 * map card: each response's shapes with the response they came in (the first MAX_FEATURES; the figures count them
 * all), how many points, the total length of the lines and the total area of the shapes (as measured when answered),
 * and the latest LATEST for the table. Coloured by a choice question when the chart says so: each response's shapes
 * take its answer, the most common COLOURS answers listed with their counts, the rest folded into "Other values".
 * Captioned by another question when the chart says so (a school's name, say): each shape carries that answer, so the
 * map names what a point is without opening the response.
 */
class LocationSummary extends Summary
{
    /** Most shapes sent to the map. */
    const MAX_FEATURES = 2000;

    /** How many of the latest locations the table lists. */
    const LATEST = 10;

    /** Most answers of the colour question that get a colour of their own. */
    const COLOURS = 8;

    /** Longest caption kept, in characters. */
    const CAPTION_LENGTH = 120;

    /** @var list<array{response: string, reference: string, geometry: array<string, mixed>, colour: ?string, caption: ?string}> */
    private array $features = [];

    /** Shapes in all, whether or not they're on the map. */
    private int $shapes = 0;

    private int $points = 0;

    /** Metres of line, as measured when answered. */
    private float $length = 0;

    /** Square metres of shapes and circles, as measured (circles worked out from their radius). */
    private float $area = 0;

    /** @var list<array{response: string, reference: string, geometry: array<string, mixed>, caption: ?string}> */
    private array $latest = [];

    /** @var array<string, int> responses per answer of the colour question */
    private array $colourCounts = [];

    public function __construct(Question $question, public readonly ?Question $colourBy = null, public readonly ?Question $captionBy = null)
    {
        parent::__construct($question);
    }

    /** {@inheritDoc} */
    protected function collect(mixed $value, array $data, array $response): bool
    {
        $geometries = is_array($value) ? $this->geometries($value) : [];
        if (! $geometries) {
            return false;
        }

        $colour = $this->colourBy ? $this->colourOf($data[$this->colourBy->key()] ?? null) : null;
        $caption = $this->captionBy ? $this->captionOf($data[$this->captionBy->key()] ?? null) : null;
        if ($this->colourBy) {
            $this->colourCounts[$colour ?? ''] = ($this->colourCounts[$colour ?? ''] ?? 0) + 1;
        }

        foreach ($geometries as $geometry) {
            $this->shapes++;
            $properties = is_array($geometry['properties'] ?? null) ? $geometry['properties'] : [];
            $shapeType = $properties['shapeType'] ?? null;
            if ($geometry['type'] === 'Point' && ! in_array($shapeType, ['circle', 'circlemarker'], true)) {
                $this->points++;
            }
            if ($geometry['type'] === 'LineString' && is_numeric($properties['length'] ?? null)) {
                $this->length += (float) $properties['length'];
            }
            if ($geometry['type'] === 'Polygon' && is_numeric($properties['area'] ?? null)) {
                $this->area += (float) $properties['area'];
            }
            if ($shapeType === 'circle' && is_numeric($properties['radius'] ?? null)) {
                $this->area += M_PI * (float) $properties['radius'] ** 2;
            }
            if (count($this->features) < self::MAX_FEATURES) {
                $this->features[] = ['response' => $response['hash'], 'reference' => $response['reference'], 'geometry' => $geometry, 'colour' => $colour, 'caption' => $caption];
            }
        }

        // responses stream oldest first; keep the newest few
        $this->latest[] = ['response' => $response['hash'], 'reference' => $response['reference'], 'geometry' => $geometries[0] + ['count' => count($geometries)], 'caption' => $caption];
        $this->latest = array_slice($this->latest, -self::LATEST);

        return true;
    }

    /** {@inheritDoc} */
    protected function details(): array
    {
        [$colours, $folded] = $this->colours();

        return [
            'shapes' => $this->shapes,
            'points' => $this->points,
            'length' => round($this->length, 1),
            'area' => round($this->area, 1),
            'features' => array_map(fn (array $feature) => [
                ...$feature,
                'colour' => $feature['colour'] === null ? null : ($folded[$feature['colour']] ?? $feature['colour']),
            ], $this->features),
            'mapped' => count($this->features),
            'colourBy' => $this->colourBy ? ['name' => $this->colourBy->name(), 'title' => $this->colourBy->title()] : null,
            'captionBy' => $this->captionBy ? ['name' => $this->captionBy->name(), 'title' => $this->captionBy->title()] : null,
            'colours' => $colours,
            'latest' => array_reverse($this->latest),
            'map' => array_filter([
                'tiles' => $this->question->element['tileLayerUrl'] ?? null,
                'attribution' => $this->question->element['tileLayerAttribution'] ?? null,
                'latitude' => $this->question->element['defaultLatitude'] ?? null,
                'longitude' => $this->question->element['defaultLongitude'] ?? null,
                'zoom' => $this->question->element['defaultZoom'] ?? null,
            ], fn ($value) => $value !== null && $value !== ''),
        ];
    }

    /**
     * The answer's readable geometries: one, or a GeometryCollection's. Each needs coordinates of the right shape.
     *
     * @param  array<string, mixed>  $value
     * @return list<array<string, mixed>>
     */
    private function geometries(array $value): array
    {
        $all = ($value['type'] ?? null) === 'GeometryCollection' && is_array($value['geometries'] ?? null) ? $value['geometries'] : [$value];

        return array_values(array_filter($all, function ($geometry) {
            if (! is_array($geometry)) {
                return false;
            }
            $pair = fn ($point) => is_array($point) && is_numeric($point[0] ?? null) && is_numeric($point[1] ?? null);
            $coordinates = $geometry['coordinates'] ?? null;

            return match ($geometry['type'] ?? null) {
                'Point' => $pair($coordinates),
                'LineString' => is_array($coordinates) && count($coordinates) >= 2 && collect($coordinates)->every($pair),
                'Polygon' => is_array($coordinates[0] ?? null) && count($coordinates[0]) >= 4 && collect($coordinates[0])->every($pair),
                default => false,
            };
        }));
    }

    /** The caption question's answer as one short line (a choice's text, a number, a name), or null when it's empty. */
    private function captionOf(mixed $answer): ?string
    {
        $text = SurveyAnswers::format($answer, ['type' => $this->captionBy->type(), 'choices' => $this->captionBy->choices()]);

        return $text === '' ? null : Str::limit($text, self::CAPTION_LENGTH);
    }

    /** The colour question's answer as a label (a choice's text, Yes / No), or null when it wasn't answered. */
    private function colourOf(mixed $answer): ?string
    {
        if (is_array($answer)) {
            $answer = array_is_list($answer) ? ($answer[0] ?? null) : null;
        }
        if (is_bool($answer)) {
            return $answer ? ($this->colourBy->label('labelTrue') ?? __('Yes')) : ($this->colourBy->label('labelFalse') ?? __('No'));
        }
        if (! is_scalar($answer) || $answer === '') {
            return null;
        }

        return $this->colourBy->choices()[(string) $answer] ?? (string) $answer;
    }

    /**
     * The legend: the most common answers of the colour question with their counts, the rest as "Other values" (and
     * the responses that skipped it as "No answer"); and which answers were folded into "Other values".
     *
     * @return array{0: list<array{label: string, count: int, special: ?string}>, 1: array<string, string>}
     */
    private function colours(): array
    {
        if (! $this->colourBy) {
            return [[], []];
        }

        $counts = $this->colourCounts;
        $skipped = $counts[''] ?? 0;
        unset($counts['']);
        arsort($counts);

        $kept = array_slice($counts, 0, self::COLOURS, true);
        $rest = array_slice($counts, self::COLOURS, null, true);
        $other = __('Other values');
        $legend = array_map(fn ($label, $count) => ['label' => (string) $label, 'count' => $count, 'special' => null], array_keys($kept), $kept);
        if ($rest) {
            $legend[] = ['label' => $other, 'count' => array_sum($rest), 'special' => 'rest'];
        }
        if ($skipped) {
            $legend[] = ['label' => __('No answer'), 'count' => $skipped, 'special' => 'none'];
        }

        return [$legend, array_fill_keys(array_map('strval', array_keys($rest)), $other)];
    }
}
