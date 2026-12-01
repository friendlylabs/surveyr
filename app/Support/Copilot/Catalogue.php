<?php

namespace App\Support\Copilot;

/**
 * Catalogue
 *
 * The SurveyJS element types as the builder has them, read from its live Serializer and posted with each assistant
 * request (resources/js/surveyjs/catalogue.js), so the model's lookups and the edit checks match the code exactly. It
 * costs the request bytes, never the model's tokens: only what describe_type asks for reaches the model.
 *
 * Shape: { types: { "<type>": { kind: question|panel|page|survey, names: [every property name], props: [own
 * properties], hints: [text] } } }, each property { name, type?, choices?, default?, when?, hint?, nested?: { by,
 * classes: { "<value of by>": [properties] } } }. A question type's own properties leave out those of "question".
 */
class Catalogue
{
    /** Lines a describe_type answer runs to, at most, per type (the longest types are cut, with a note). */
    const MAX_LINES = 80;

    /**
     * @param  array<string, array<string, mixed>>  $types
     */
    public function __construct(private array $types) {}

    /**
     * The catalogue from a request's input, keeping only well-formed entries.
     *
     * @param  array<string, mixed>  $input
     */
    public static function from(array $input): self
    {
        $types = [];
        foreach ((array) ($input['types'] ?? []) as $type => $entry) {
            if (is_string($type) && is_array($entry) && in_array($entry['kind'] ?? null, ['question', 'panel', 'page', 'survey'], true)) {
                $types[$type] = [
                    'kind' => $entry['kind'],
                    'names' => array_values(array_filter((array) ($entry['names'] ?? []), 'is_string')),
                    'props' => array_values(array_filter((array) ($entry['props'] ?? []), fn ($prop) => is_array($prop) && is_string($prop['name'] ?? null))),
                    'hints' => array_values(array_filter((array) ($entry['hints'] ?? []), 'is_string')),
                ];
            }
        }

        return new self($types);
    }

    /** Whether the type exists. */
    public function has(string $type): bool
    {
        return isset($this->types[$type]);
    }

    /** The type's kind (question, panel, page, survey), or null. */
    public function kind(string $type): ?string
    {
        return $this->types[$type]['kind'] ?? null;
    }

    /**
     * Every property name the type has.
     *
     * @return list<string>
     */
    public function names(string $type): array
    {
        return $this->types[$type]['names'] ?? [];
    }

    /**
     * A property of the type (its own, or one every question has), or null.
     *
     * @return array<string, mixed>|null
     */
    public function property(string $type, string $name): ?array
    {
        foreach ([$type, $this->kind($type) === 'question' ? 'question' : null] as $source) {
            foreach ($this->types[$source]['props'] ?? [] as $prop) {
                if ($prop['name'] === $name) {
                    return $prop;
                }
            }
        }

        return null;
    }

    /**
     * The element types a form can hold (questions and panels).
     *
     * @return list<string>
     */
    public function elementTypes(): array
    {
        return array_keys(array_filter($this->types, fn ($entry, $type) => in_array($entry['kind'], ['question', 'panel'], true) && $type !== 'question', ARRAY_FILTER_USE_BOTH));
    }

    /** describe_type's answer for one type. */
    public function describe(string $type): string
    {
        if ($type === 'theme') {
            return ThemeGuide::text();
        }
        if (! $this->has($type)) {
            return "{$type}: unknown. Valid types: ".implode(', ', [...$this->elementTypes(), 'question', 'panel', 'page', 'survey', 'theme']);
        }

        $entry = $this->types[$type];
        $lines = [$type.($entry['kind'] === 'question' && $type !== 'question' ? ' (also every "question" property):' : ':')];
        $plain = [];
        $conditional = [];
        foreach ($entry['props'] as $prop) {
            if (! empty($prop['nested']['classes'])) {
                $lines[] = ' '.$this->format($prop);
                $lines[] = ' '.$prop['name'].', by '.($prop['nested']['by'] ?? 'type').':';
                foreach ($prop['nested']['classes'] as $key => $props) {
                    $lines[] = "  {$key}: ".implode(', ', array_map(fn ($nested) => $this->format($nested), (array) $props));
                }

                continue;
            }
            if (filled($prop['when'] ?? null)) {
                $conditional[$prop['when']][] = $this->format($prop);
            } else {
                $plain[] = $this->format($prop);
            }
        }
        foreach (array_chunk($plain, 8) as $chunk) {
            $lines[] = ' '.implode(', ', $chunk);
        }
        foreach ($conditional as $when => $props) {
            $lines[] = " when {$when}: ".implode(', ', $props);
        }
        foreach ($entry['hints'] as $hint) {
            $lines[] = ' '.$hint;
        }

        if (count($lines) > self::MAX_LINES) {
            $lines = [...array_slice($lines, 0, self::MAX_LINES), ' (more properties exist; ask read_question for one in use)'];
        }

        return implode("\n", $lines);
    }

    /** One property in the shorthand name:type(allowed|values)=default, with its hint. */
    private function format(array $prop): string
    {
        $text = $prop['name'];
        $type = $prop['type'] ?? 'string';
        if (! in_array($type, ['string', 'text'], true)) {
            $text .= ':'.$type;
        }
        if (! empty($prop['choices']) && is_array($prop['choices'])) {
            $text .= '('.implode('|', array_map(fn ($choice) => is_bool($choice) ? ($choice ? 'true' : 'false') : (string) $choice, $prop['choices'])).')';
        }
        if (array_key_exists('default', $prop) && $prop['default'] !== null && $prop['default'] !== '' && ! is_array($prop['default'])) {
            $text .= '='.(is_bool($prop['default']) ? ($prop['default'] ? 'true' : 'false') : $prop['default']);
        }
        if (filled($prop['hint'] ?? null)) {
            $text .= ' ('.$prop['hint'].')';
        }

        return $text;
    }
}
