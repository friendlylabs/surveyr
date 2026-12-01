<?php

namespace App\Support\Copilot;

use App\Models\Form;
use App\Models\FormAsset;
use App\Models\Zone;
use App\Support\Zones\ZoneFeed;
use Illuminate\Support\Str;

/**
 * FormAssistant
 *
 * The Creator assistant: runs the model's tool loop for one instruction and answers with what the builder should do.
 * The fixed prompt and tools come first (Prompt, cached by the service); then the earlier turns; then the form's
 * outline, its theme with its uploaded images, the workspace's zones (so the model links fields to them unasked) and the
 * instruction. The model reads questions (read_question), types (describe_type, from the builder's Catalogue) and zones
 * (describe_zone), then submits its edits (submit_operations) or asks the user one question (ask_user); both are
 * checked first (EditChecker) and problems go back to the model, within MAX_ROUNDS.
 *   $assistant->run($instruction, $history)
 *     ['message', 'operations', 'theme'] | ['message', 'question', 'options', 'multiple', 'operations', 'theme'] | ['error']
 */
class FormAssistant
{
    /** Model calls per instruction, at most. */
    const MAX_ROUNDS = 8;

    /** Earlier turns sent, at most (the latest). */
    const MAX_HISTORY = 20;

    /** Sample values per column describe_zone gives. */
    const SAMPLES = 3;

    /** @var list<string> the types describe_type gave in this run */
    private array $described = [];

    /**
     * @param  array<string, mixed>  $content  the form's SurveyJS JSON, as the builder has it now
     * @param  array<string, mixed>  $theme  the form's theme choices now
     */
    public function __construct(
        private Form $form,
        private array $content,
        private array $theme,
        private Catalogue $catalogue,
        private ChatClient $client,
    ) {}

    /**
     * Runs the instruction.
     *
     * @param  list<array{role: string, text: string}>  $history
     * @return array<string, mixed>
     */
    public function run(string $instruction, array $history = []): array
    {
        $messages = $this->messages($instruction, $history);
        $tools = Prompt::tools();

        for ($round = 0; $round < self::MAX_ROUNDS; $round++) {
            $result = $this->client->complete($messages, $tools);
            if (isset($result['error'])) {
                return ['error' => $result['error']];
            }

            $message = $result['message'];
            $calls = array_values(array_filter((array) ($message['tool_calls'] ?? []), fn ($call) => is_array($call) && isset($call['function']['name'])));
            $text = trim((string) ($message['content'] ?? ''));
            if ($calls === []) {
                // an answer to a question about the form: nothing to change
                return ['message' => $text !== '' ? $text : __('No changes for that instruction.'), 'operations' => [], 'theme' => null];
            }

            $messages[] = array_filter(['role' => 'assistant', 'content' => $message['content'] ?? null, 'tool_calls' => $calls], fn ($value) => $value !== null);
            $done = null;
            foreach ($calls as $call) {
                $arguments = json_decode((string) ($call['function']['arguments'] ?? '{}'), true);
                $answer = $done !== null
                    ? ['error' => 'skipped: an earlier call this turn already finished it']
                    : $this->call($call['function']['name'], is_array($arguments) ? $arguments : [], $text, $done);
                $messages[] = ['role' => 'tool', 'tool_call_id' => (string) ($call['id'] ?? ''), 'content' => is_string($answer) ? $answer : json_encode($answer, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)];
            }
            if ($done !== null) {
                return $done;
            }
        }

        return ['error' => __('The assistant couldn\'t finish that in :rounds steps. Try a smaller change.', ['rounds' => self::MAX_ROUNDS])];
    }

    /**
     * Answers one tool call; a finishing call (accepted edits, or a question for the user) sets $done.
     *
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>|null  $done
     * @return array<string, mixed>|string
     */
    private function call(string $name, array $arguments, string $text, ?array &$done): array|string
    {
        return match ($name) {
            'read_question' => $this->readQuestion((string) ($arguments['name'] ?? '')),
            'describe_type' => $this->describeType((array) ($arguments['types'] ?? [])),
            'describe_zone' => $this->describeZone((string) ($arguments['zone'] ?? '')),
            'submit_operations' => $this->finish($arguments, $text, $done, asking: false),
            'ask_user' => $this->finish($arguments, $text, $done, asking: true),
            default => ['error' => "unknown tool {$name}"],
        };
    }

    /**
     * Checks the edits (and a question's shape); on success sets $done with what the builder applies.
     *
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>|null  $done
     * @return array<string, mixed>
     */
    private function finish(array $arguments, string $text, ?array &$done, bool $asking): array
    {
        $problems = [];
        if ($asking) {
            $problems = $this->questionProblems($arguments);
        }

        $operations = $arguments['operations'] ?? [];
        $checked = (new EditChecker($this->form, $this->content, $this->catalogue, $this->theme, $this->zones(), $this->uploads(), $this->described))->check($operations);
        $problems = [...$problems, ...($checked['problems'] ?? [])];
        if ($problems) {
            return ['error' => 'invalid', 'problems' => $problems];
        }

        $done = [
            // the sentence comes as the tool's message field (models often leave the message text empty when they call
            // a tool), else the message text; with neither, the builder's card lists the changes on its own
            'message' => trim((string) ($arguments['message'] ?? '')) ?: $text,
            'operations' => $checked['operations'],
            'theme' => $checked['theme'],
        ];
        if ($asking) {
            $done += [
                'question' => trim($arguments['question']),
                'options' => array_map(fn ($option) => [
                    'label' => trim($option['label']),
                    'description' => trim((string) ($option['description'] ?? '')),
                    // with several to tick, the ones it would include start ticked
                    'recommended' => (bool) ($option['recommended'] ?? false),
                ], $arguments['options']),
                'multiple' => (bool) ($arguments['multiple'] ?? false),
            ];
        }

        return ['ok' => true];
    }

    /**
     * What's wrong with a question for the user: one question, 2-4 short, distinct answers (up to 8 to tick), not a bare
     * go-ahead, no "Other".
     *
     * @param  array<string, mixed>  $arguments
     * @return list<string>
     */
    private function questionProblems(array $arguments): array
    {
        $problems = [];
        $question = trim((string) ($arguments['question'] ?? ''));
        if ($question === '' || mb_strlen($question) > 160) {
            $problems[] = 'question must be one short question.';
        }
        $options = array_values(array_filter((array) ($arguments['options'] ?? []), fn ($option) => is_array($option) && filled($option['label'] ?? null)));
        // one answer: 2-4 to pick from; several to tick (the questions a form should have): up to 8
        $most = ($arguments['multiple'] ?? false) ? 8 : 4;
        if (count($options) < 2 || count($options) > $most) {
            $problems[] = "give 2 to {$most} options.";
        }
        $labels = array_map(fn ($option) => mb_strtolower(trim($option['label'])), $options);
        if (count(array_unique($labels)) !== count($labels)) {
            $problems[] = 'each option needs a different label.';
        }
        if (array_filter($labels, fn ($label) => str_word_count($label) > 5)) {
            $problems[] = 'keep each label to 1-4 words; put the rest in description.';
        }
        if ($labels !== [] && ! array_diff($labels, ['yes', 'no', 'ok', 'proceed', 'cancel', 'continue', 'stop'])) {
            $problems[] = 'don\'t ask for a go-ahead: do it, or offer real alternatives.';
        }
        // the user can always type their own answer, so an "Other" button only sends the word back
        if (array_filter($labels, fn ($label) => preg_match('/^(other|something else|none of these|else)\b/u', $label))) {
            $problems[] = 'don\'t offer "Other": the user can always type their own answer. Offer only real choices.';
        }

        return $problems;
    }

    /** read_question: one question's (or panel's) JSON. */
    private function readQuestion(string $name): array
    {
        $found = null;
        $walk = function (array $elements) use (&$walk, &$found, $name): void {
            foreach ($elements as $element) {
                if ($found === null && is_array($element)) {
                    if (($element['name'] ?? null) === $name) {
                        $found = $element;
                    }
                    $walk((array) ($element['elements'] ?? []));
                    $walk((array) ($element['templateElements'] ?? []));
                }
            }
        };
        foreach ((array) ($this->content['pages'] ?? []) as $page) {
            $walk((array) ($page['elements'] ?? []));
        }

        return $found ?? ['error' => 'not_found'];
    }

    /**
     * describe_type: each type's summary; remembered, so the checks know what was looked up.
     *
     * @param  list<mixed>  $types
     */
    private function describeType(array $types): string
    {
        $types = array_slice(array_values(array_unique(array_filter($types, 'is_string'))), 0, 6);
        $this->described = array_values(array_unique([...$this->described, ...$types]));

        return implode("\n\n", array_map(fn ($type) => $this->catalogue->describe($type), $types)) ?: 'Give one or more types.';
    }

    /** describe_zone: each sheet's row count and a few sample values per column. */
    private function describeZone(string $name): array
    {
        $zone = Zone::query()->where('is_public', true)->get()->first(fn (Zone $zone) => mb_strtolower($zone->name) === mb_strtolower($name));
        if ($zone === null) {
            return ['error' => 'not_found', 'zones' => array_column($this->zones(), 'name')];
        }

        $sheets = [];
        foreach (ZoneFeed::data($zone) as $sheet => $rows) {
            $columns = [];
            foreach (array_keys($rows[0] ?? []) as $column) {
                $columns[$column] = array_slice(array_values(array_unique(array_filter(array_column($rows, $column), fn ($value) => $value !== null))), 0, self::SAMPLES);
            }
            $sheets[$sheet] = ['rows' => count($rows), 'columns' => $columns];
        }

        return ['zone' => $zone->name, 'sheets' => $sheets];
    }

    /**
     * The conversation: the fixed prompt, the earlier turns, then this request's form, theme, zones and instruction.
     *
     * @param  list<array{role: string, text: string}>  $history
     * @return list<array<string, mixed>>
     */
    private function messages(string $instruction, array $history): array
    {
        $messages = [['role' => 'system', 'content' => Prompt::SYSTEM]];
        foreach (array_slice($history, -self::MAX_HISTORY) as $turn) {
            if (in_array($turn['role'] ?? null, ['user', 'assistant'], true) && filled($turn['text'] ?? null)) {
                $messages[] = ['role' => $turn['role'], 'content' => Str::limit((string) $turn['text'], 2000)];
            }
        }

        $zones = array_map(fn ($zone) => $zone['name'].': '.implode('; ', array_map(
            fn ($sheet, $columns) => $sheet.' ['.implode(', ', $columns).']', array_keys($zone['sheets']), $zone['sheets'])), $this->zones());
        $theme = implode(' ', array_map(fn ($key, $value) => "{$key}=".(is_scalar($value) ? $value : json_encode($value)),
            array_keys(array_filter($this->theme, fn ($value) => $value !== null)), array_filter($this->theme, fn ($value) => $value !== null)));
        $uploads = implode(', ', array_map(fn ($upload) => $upload['name'], $this->uploads()));

        $messages[] = ['role' => 'user', 'content' => implode("\n", [
            'FORM_OUTLINE: '.json_encode($this->outline(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'THEME: '.($theme ?: 'defaults').' · uploads: '.($uploads ?: 'none'),
            'ZONES:'.($zones ? "\n".implode("\n", $zones) : ' none'),
            'INSTRUCTION: '.$instruction,
        ])];

        return $messages;
    }

    /**
     * The form as the model first sees it: its title, then each page with its questions' names, types and titles
     * (panels with their own questions), no other properties (read_question has those).
     *
     * @return array<string, mixed>
     */
    private function outline(): array
    {
        $elements = function (array $items) use (&$elements): array {
            $out = [];
            foreach ($items as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $node = ['name' => $item['name'] ?? '', 'type' => $item['type'] ?? ''];
                if (filled($title = self::title($item['title'] ?? null))) {
                    $node['title'] = $title;
                }
                if (isset($item['choicesByUrl']['url'])) {
                    $node['zone'] = true;
                }
                $children = (array) ($item['elements'] ?? $item['templateElements'] ?? []);
                if ($children) {
                    $node['elements'] = $elements($children);
                }
                $out[] = $node;
            }

            return $out;
        };

        return array_filter([
            'title' => self::title($this->content['title'] ?? null),
            'pages' => array_map(fn ($page) => array_filter([
                'name' => $page['name'] ?? '',
                'title' => self::title($page['title'] ?? null),
                'elements' => $elements((array) ($page['elements'] ?? [])),
            ], fn ($value) => $value !== null && $value !== ''), array_values(array_filter((array) ($this->content['pages'] ?? []), 'is_array'))),
        ], fn ($value) => $value !== null);
    }

    /** A title as text (the default locale's, for a translated one), shortened. */
    private static function title(mixed $title): ?string
    {
        if (is_array($title)) {
            $title = $title['default'] ?? reset($title);
        }

        return is_string($title) && $title !== '' ? Str::limit($title, 80) : null;
    }

    /** @var list<array{name: string, url: string, sheets: array<string, list<string>>}>|null */
    private ?array $zones = null;

    /**
     * The workspace's zones with a public link, each sheet with its columns (as forms read them).
     *
     * @return list<array{name: string, url: string, sheets: array<string, list<string>>}>
     */
    private function zones(): array
    {
        return $this->zones ??= Zone::query()->where('is_public', true)->with('sheets')->orderBy('name')->get()
            ->map(fn (Zone $zone) => [
                'name' => $zone->name,
                'url' => $zone->publicUrl(),
                'sheets' => $zone->sheets->mapWithKeys(fn ($sheet) => [$sheet->name => array_column(ZoneFeed::columns($sheet), 'name')])->all(),
            ])->values()->all();
    }

    /** @var list<array{name: string, hash: string, url: string}>|null */
    private ?array $uploads = null;

    /**
     * The form's uploaded images.
     *
     * @return list<array{name: string, hash: string, url: string}>
     */
    private function uploads(): array
    {
        return $this->uploads ??= FormAsset::query()->whereBelongsTo($this->form)->where('type', 'like', 'image/%')->latest()->limit(50)->get()
            ->map(fn (FormAsset $asset) => ['name' => $asset->name, 'hash' => $asset->hash, 'url' => $asset->setRelation('form', $this->form)->url()])->all();
    }
}
