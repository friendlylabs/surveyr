<?php

namespace App\Support\Api;

use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * LlmsText
 *
 * The API docs as one plain Markdown file for language models and coding assistants (the llms.txt convention), served
 * at /docs/api/llms.txt beside the docs page. Built from the same OpenAPI document Scramble makes for the page, so the
 * two never disagree: the API's name, how to authenticate, then each section's endpoints in the docs' order, each with
 * what it does, its parameters, its request body's fields and its replies.
 *   LlmsText::from($openApi, $specUrl)
 */
class LlmsText
{
    /** How deep a request body's nested fields are listed. */
    const MAX_DEPTH = 3;

    /** @var array<string, mixed> the OpenAPI document being written out */
    private array $spec = [];

    /**
     * The Markdown for the OpenAPI document.
     *
     * @param  array<string, mixed>  $spec
     */
    public static function from(array $spec, string $specUrl): string
    {
        $writer = new self;
        $writer->spec = $spec;

        return $writer->write($specUrl);
    }

    /** The whole file. */
    private function write(string $specUrl): string
    {
        $lines = ['# '.($this->spec['info']['title'] ?? config('app.name').' API'), ''];
        if ($description = $this->spec['info']['description'] ?? null) {
            $lines[] = '> '.str_replace("\n", "\n> ", trim($description));
            $lines[] = '';
        }
        $lines[] = '- Base URL: '.($this->spec['servers'][0]['url'] ?? url('/api/v2'));
        $lines[] = '- Authentication: send `Authorization: Bearer <key>` with every request, except the Auth endpoints marked "no key needed".';
        $lines[] = '- Requests and replies are JSON (`Accept: application/json`). Errors reply `{success: false, message, errors?}`; a single record replies `{data: {...}}`, a list `{data: [...], links, meta}`.';
        $lines[] = '- Full OpenAPI document: '.$specUrl;
        $lines[] = '';

        foreach ($this->sections() as $section => $operations) {
            $lines[] = '## '.$section;
            $lines[] = '';
            if ($about = self::paragraphs((string) $this->tagDescription($section))) {
                $lines[] = $about;
                $lines[] = '';
            }
            foreach ($operations as [$method, $path, $operation]) {
                array_push($lines, ...$this->operation($method, $path, $operation));
            }
        }

        return rtrim(implode("\n", $lines))."\n";
    }

    /**
     * The operations grouped by their first tag, sections in the docs' order.
     *
     * @return array<string, list<array{0: string, 1: string, 2: array<string, mixed>}>>
     */
    private function sections(): array
    {
        $sections = [];
        foreach ($this->spec['tags'] ?? [] as $tag) {
            $sections[$tag['name']] = [];
        }
        foreach ($this->spec['paths'] ?? [] as $path => $methods) {
            foreach ($methods as $method => $operation) {
                if (! is_array($operation) || ! in_array($method, ['get', 'post', 'put', 'patch', 'delete'], true)) {
                    continue;
                }
                $sections[$operation['tags'][0] ?? 'Other'][] = [strtoupper($method), $path, $operation];
            }
        }

        return array_filter($sections);
    }

    /** A section's description, from its tag. */
    private function tagDescription(string $name): ?string
    {
        foreach ($this->spec['tags'] ?? [] as $tag) {
            if ($tag['name'] === $name) {
                return $tag['description'] ?? null;
            }
        }

        return null;
    }

    /**
     * One endpoint: its line, what it does, parameters, body and replies.
     *
     * @param  array<string, mixed>  $operation
     * @return list<string>
     */
    private function operation(string $method, string $path, array $operation): array
    {
        $lines = ['### '.($operation['summary'] ?? $method.' '.$path), '', "`{$method} {$path}`".(($operation['security'] ?? null) === [] ? ' (no key needed)' : ''), ''];
        if ($description = self::paragraphs((string) ($operation['description'] ?? ''))) {
            $lines[] = $description;
            $lines[] = '';
        }

        $parameters = array_map(fn ($parameter) => $this->resolve($parameter), $operation['parameters'] ?? []);
        if ($parameters) {
            $lines[] = 'Parameters:';
            foreach ($parameters as $parameter) {
                $lines[] = '- `'.$parameter['name'].'` ('.$parameter['in'].', '.$this->type($parameter['schema'] ?? []).(! empty($parameter['required']) ? ', required' : '').')'
                    .$this->about($parameter['description'] ?? $parameter['schema']['description'] ?? null, $parameter['example'] ?? $parameter['schema']['examples'][0] ?? null);
            }
            $lines[] = '';
        }

        $body = $operation['requestBody']['content'] ?? [];
        if ($body) {
            $type = array_key_first($body);
            $lines[] = "Body ({$type}):";
            array_push($lines, ...$this->fields($this->resolve($body[$type]['schema'] ?? []), 0));
            $lines[] = '';
        }

        $replies = [];
        foreach ($operation['responses'] ?? [] as $status => $response) {
            $response = $this->resolve($response);
            $said = (string) Str::of((string) ($response['description'] ?? ''))->squish();
            $replies[] = "`{$status}` ".($said !== '' ? $said : (Response::$statusTexts[(int) $status] ?? ''));
        }
        if ($replies) {
            $lines[] = 'Replies: '.implode('; ', $replies);
            $lines[] = '';
        }

        return $lines;
    }

    /**
     * A schema's fields as a list, nested objects indented.
     *
     * @param  array<string, mixed>  $schema
     * @return list<string>
     */
    private function fields(array $schema, int $depth): array
    {
        $lines = [];
        $required = $schema['required'] ?? [];
        foreach ($schema['properties'] ?? [] as $name => $field) {
            $field = $this->resolve($field);
            $lines[] = str_repeat('  ', $depth).'- `'.$name.'` ('.$this->type($field).(in_array($name, $required, true) ? ', required' : '').')'
                .$this->about($field['description'] ?? null, $field['examples'][0] ?? null);
            $items = $this->resolve($field['items'] ?? []);
            $nested = ($field['properties'] ?? null) ? $field : (($items['properties'] ?? null) ? $items : null);
            if ($nested && $depth + 1 < self::MAX_DEPTH) {
                array_push($lines, ...$this->fields($nested, $depth + 1));
            }
        }

        return $lines;
    }

    /** A schema's type as it reads: string, integer, array of string, one of ..., nullable. */
    private function type(array $schema): string
    {
        $schema = $this->resolve($schema);
        $type = $schema['type'] ?? null;
        $nullable = false;
        if (is_array($type)) {
            $nullable = in_array('null', $type, true);
            $type = implode(' | ', array_diff($type, ['null']));
        }
        $text = match (true) {
            isset($schema['enum']) => 'one of '.implode(', ', array_map(fn ($value) => '`'.json_encode($value).'`', $schema['enum'])),
            $type === 'array' => 'array of '.$this->type($schema['items'] ?? []),
            isset($schema['format']) && $type => $type.' <'.$schema['format'].'>',
            (bool) $type => $type,
            isset($schema['anyOf']) || isset($schema['oneOf']) => implode(' | ', array_map(fn ($option) => $this->type($option), $schema['anyOf'] ?? $schema['oneOf'])),
            default => 'any',
        };

        return $nullable ? $text.', nullable' : $text;
    }

    /** Text with its wrapped lines joined, paragraphs kept apart. */
    private static function paragraphs(string $text): string
    {
        return collect(preg_split('/
\s*
/', trim($text)))->map(fn (string $paragraph) => (string) Str::of($paragraph)->squish())->filter()->implode('

');
    }

    /** ": its description (e.g. its example)", or nothing. */
    private function about(?string $description, mixed $example): string
    {
        $text = trim((string) Str::of((string) $description)->squish());
        if ($example !== null && $example !== '') {
            $text .= ($text !== '' ? ' ' : '').'e.g. `'.(is_scalar($example) ? $example : json_encode($example)).'`';
        }

        return $text !== '' ? ': '.$text : '';
    }

    /**
     * A schema, parameter or response with its $ref followed into the document's components.
     *
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>
     */
    private function resolve(array $node): array
    {
        for ($guard = 0; isset($node['$ref']) && $guard < 10; $guard++) {
            $path = explode('/', ltrim(str_replace('#/', '', $node['$ref']), '/'));
            $node = data_get($this->spec, implode('.', $path), []);
        }

        return is_array($node) ? $node : [];
    }
}
