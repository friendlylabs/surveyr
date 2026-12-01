<?php

namespace App\Support\Copilot;

use App\Models\Form;
use App\Support\FormTheme;
use Illuminate\Support\Facades\Validator;

/**
 * EditChecker
 *
 * Checks the Creator assistant's edits before they reach the builder, playing them in order on a copy of the form so a
 * later edit may use what an earlier one added. Each problem goes back to the model to fix: unknown types, properties
 * or values (against the builder's own Catalogue), names that don't exist or already do, conditions naming questions
 * that don't exist, a custom type, input mask or the theme used without describe_type first, zone sheets or columns that
 * don't exist, and theme choices FormTheme refuses. Zone edits become the question's choices link (as
 * pages/zone-choices.js writes it) and theme images their upload's address, so the model never handles links.
 *   $checker->check($operations)   ['problems' => [...]] or ['operations' => [...], 'theme' => merged theme or null]
 */
class EditChecker
{
    /** Question types whose choices can come from a zone. */
    const CHOICE_TYPES = ['dropdown', 'tagbox', 'radiogroup', 'checkbox'];

    /** Types the model must look up first (describe_type), and the type that holds input masks. */
    const LOOK_UP_FIRST = ['geolocation', 'microphone'];

    /** Survey properties that are never set by the assistant (files are always uploaded). */
    const NEVER = ['storeDataAsText'];

    /** Names an expression may use that aren't questions. */
    const EXPRESSION_PREFIXES = ['row', 'panel', 'item', 'choice', 'parentpanel', 'rowindex', 'itemindex', 'visiblerowindex', 'pageno', 'pagecount', 'locale', 'rowname', 'rowtitle', 'composite'];

    /** @var list<array<string, mixed>> the pages being played on */
    private array $pages;

    /** @var list<string> */
    private array $problems = [];

    /**
     * @param  array<string, mixed>  $content  the form's SurveyJS JSON, as the builder has it now
     * @param  array<string, mixed>  $theme  the form's theme choices now
     * @param  list<array{name: string, url: string, sheets: array<string, list<string>>}>  $zones
     * @param  list<array{name: string, hash: string, url: string}>  $uploads  the form's uploaded images
     * @param  list<string>  $described  the types describe_type gave in this run
     */
    public function __construct(
        private Form $form,
        private array $content,
        private Catalogue $catalogue,
        private array $theme,
        private array $zones,
        private array $uploads,
        private array $described,
    ) {
        $this->pages = array_values(array_filter((array) ($content['pages'] ?? []), 'is_array'));
    }

    /**
     * Checks the operations in order.
     *
     * @return array{problems?: list<string>, operations?: list<array<string, mixed>>, theme?: array<string, mixed>|null}
     */
    public function check(mixed $operations): array
    {
        if (! is_array($operations) || ! array_is_list($operations)) {
            return ['problems' => ['operations must be a list.']];
        }

        $out = [];
        $theme = null;
        foreach ($operations as $index => $op) {
            $before = count($this->problems);
            $label = 'op '.($index + 1);
            if (! is_array($op) || ! in_array($op['op'] ?? null, Prompt::OPS, true)) {
                $this->problems[] = "{$label}: unknown op.";

                continue;
            }

            $result = match ($op['op']) {
                'add_question' => $this->addQuestion($op, $label),
                'update_question' => $this->updateQuestion($op, $label),
                'remove_question' => $this->removeQuestion($op, $label),
                'move_question' => $this->moveQuestion($op, $label),
                'add_page' => $this->addPage($op, $label),
                'update_page' => $this->updatePage($op, $label),
                'remove_page' => $this->removePage($op, $label),
                'move_page' => $this->movePage($op, $label),
                'update_document' => $this->updateDocument($op, $label),
                'update_theme' => $this->updateTheme($op, $label, $theme ?? $this->theme),
                'use_zone' => $this->useZone($op, $label),
                'stop_zone' => $this->stopZone($op, $label),
            };

            if (count($this->problems) === $before && $result !== null) {
                if ($result['op'] === 'update_theme') {
                    $theme = $result['theme'];
                } else {
                    $out[] = $result;
                }
            }
        }

        return $this->problems ? ['problems' => $this->problems] : ['operations' => $out, 'theme' => $theme];
    }

    /** add_question: into an existing page or panel, with a known type and a new name. */
    private function addQuestion(array $op, string $label): ?array
    {
        $container = $this->container($op, $label);
        $spec = $op['spec'] ?? null;
        if ($container === null || ! is_array($spec)) {
            if (! is_array($spec)) {
                $this->problems[] = "{$label}: add_question needs spec.";
            }

            return null;
        }
        if (! $this->validElement($spec, $label)) {
            return null;
        }

        $op = $this->placed($op, $container);
        $index = $this->position($container['elements'], $op, 'question', $label);
        array_splice($container['elements'], $index ?? count($container['elements']), 0, [$spec]);
        $this->store($container);

        return $this->only($op, ['op', 'page_name', 'panel_name', 'spec', 'before_question_name', 'after_question_name']);
    }

    /** update_question: an existing question or panel, its own properties. */
    private function updateQuestion(array $op, string $label): ?array
    {
        $element = $this->element($op['name'] ?? null, $label);
        if ($element === null || ! $this->validPatch($op['patch'] ?? null, $element['type'] ?? '', $label)) {
            return null;
        }
        $this->gate($element['type'] ?? '', $op['patch'], $label);
        $this->replace($op['name'], [...$element, ...$op['patch']]);

        return $this->only($op, ['op', 'name', 'patch']);
    }

    private function removeQuestion(array $op, string $label): ?array
    {
        if ($this->element($op['name'] ?? null, $label) === null) {
            return null;
        }
        $this->replace($op['name'], null);

        return $this->only($op, ['op', 'name']);
    }

    private function moveQuestion(array $op, string $label): ?array
    {
        $element = $this->element($op['name'] ?? null, $label);
        if ($element === null) {
            return null;
        }
        $this->replace($op['name'], null);
        $container = $this->container($op, $label);
        if ($container === null) {
            return null;
        }
        $op = $this->placed($op, $container);
        $index = $this->position($container['elements'], $op, 'question', $label);
        array_splice($container['elements'], $index ?? count($container['elements']), 0, [$element]);
        $this->store($container);

        return $this->only($op, ['op', 'name', 'page_name', 'panel_name', 'before_question_name', 'after_question_name']);
    }

    private function addPage(array $op, string $label): ?array
    {
        $spec = $op['spec'] ?? null;
        if (! is_array($spec) || ! is_string($spec['name'] ?? null) || $spec['name'] === '') {
            $this->problems[] = "{$label}: add_page needs spec with a name.";

            return null;
        }
        if ($this->pageIndex($spec['name']) !== null) {
            $this->problems[] = "{$label}: a page named \"{$spec['name']}\" already exists.";

            return null;
        }
        $this->validKeys($spec, 'page', $label, ['elements']);
        $spec['elements'] = array_values(array_filter((array) ($spec['elements'] ?? []), 'is_array'));
        foreach ($spec['elements'] as $element) {
            $this->validElement($element, $label);
        }

        $index = $this->position($this->pages, $op, 'page', $label);
        array_splice($this->pages, $index ?? count($this->pages), 0, [$spec]);

        return $this->only($op, ['op', 'spec', 'before_page_name', 'after_page_name']);
    }

    private function updatePage(array $op, string $label): ?array
    {
        $index = $this->page($op['name'] ?? null, $label);
        if ($index === null || ! $this->validPatch($op['patch'] ?? null, 'page', $label)) {
            return null;
        }
        $this->pages[$index] = [...$this->pages[$index], ...$op['patch']];

        return $this->only($op, ['op', 'name', 'patch']);
    }

    private function removePage(array $op, string $label): ?array
    {
        $index = $this->page($op['name'] ?? null, $label);
        if ($index === null) {
            return null;
        }
        array_splice($this->pages, $index, 1);

        return $this->only($op, ['op', 'name']);
    }

    private function movePage(array $op, string $label): ?array
    {
        $index = $this->page($op['name'] ?? null, $label);
        if ($index === null) {
            return null;
        }
        [$page] = array_splice($this->pages, $index, 1);
        $at = $this->position($this->pages, $op, 'page', $label);
        array_splice($this->pages, $at ?? count($this->pages), 0, [$page]);

        return $this->only($op, ['op', 'name', 'before_page_name', 'after_page_name']);
    }

    /** update_document: the form's own settings, never theme keys. */
    private function updateDocument(array $op, string $label): ?array
    {
        $patch = $op['patch'] ?? null;
        if (is_array($patch) && ($theme = array_intersect(array_keys($patch), array_keys(FormTheme::rules($this->form))))) {
            $this->problems[] = "{$label}: ".implode(', ', $theme).' belong to the theme: use update_theme.';

            return null;
        }
        if (! $this->validPatch($patch, 'survey', $label, ['pages'])) {
            return null;
        }
        $this->content = [...$this->content, ...$patch];

        return $this->only($op, ['op', 'patch']);
    }

    /**
     * update_theme: after describe_type "theme"; images by upload name (or hash), turned into the upload's address; the
     * merged choices must pass FormTheme.
     *
     * @param  array<string, mixed>  $current
     */
    private function updateTheme(array $op, string $label, array $current): ?array
    {
        if (! in_array('theme', $this->described, true)) {
            $this->problems[] = "{$label}: call describe_type \"theme\" before update_theme.";

            return null;
        }
        $patch = $op['patch'] ?? null;
        $rules = FormTheme::rules($this->form);
        if (! is_array($patch) || $patch === []) {
            $this->problems[] = "{$label}: update_theme needs a patch.";

            return null;
        }
        if ($unknown = array_diff(array_keys($patch), array_keys($rules))) {
            $this->problems[] = "{$label}: ".implode(', ', $unknown).' are not theme settings.';

            return null;
        }

        foreach (FormTheme::IMAGE_KEYS as $key) {
            if (! array_key_exists($key, $patch) || $patch[$key] === null || $patch[$key] === '') {
                continue;
            }
            $upload = $this->upload((string) $patch[$key]);
            if ($upload === null) {
                $names = array_column($this->uploads, 'name');
                $this->problems[] = "{$label}: {$key} \"{$patch[$key]}\" isn't one of the form's uploads".($names ? ' ('.implode(', ', $names).')' : ' (it has none; the user can upload one, or attach it in the chat)').'.';

                return null;
            }
            $patch[$key] = $upload['url'];
        }

        $merged = [...$current, ...$patch];
        $validator = Validator::make($merged, $rules);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->problems[] = "{$label}: {$error}";
            }

            return null;
        }

        return ['op' => 'update_theme', 'theme' => FormTheme::clean($merged)];
    }

    /** use_zone: a choice question's choices from a zone sheet's columns, written as its choices link. */
    private function useZone(array $op, string $label): ?array
    {
        $element = $this->element($op['name'] ?? null, $label);
        if ($element === null) {
            return null;
        }
        if (! in_array($element['type'] ?? null, self::CHOICE_TYPES, true)) {
            $this->problems[] = "{$label}: only ".implode(', ', self::CHOICE_TYPES).' questions can use a zone.';

            return null;
        }

        $zone = collect($this->zones)->first(fn ($zone) => mb_strtolower($zone['name']) === mb_strtolower((string) ($op['zone'] ?? '')));
        if ($zone === null) {
            $this->problems[] = "{$label}: no zone \"".($op['zone'] ?? '').'". Zones: '.(implode(', ', array_column($this->zones, 'name')) ?: 'none').'.';

            return null;
        }
        $sheet = $op['sheet'] ?? null;
        if (! is_string($sheet) || ! array_key_exists($sheet, $zone['sheets'])) {
            $this->problems[] = "{$label}: zone \"{$zone['name']}\" has no sheet \"".($sheet ?? '').'". Sheets: '.implode(', ', array_keys($zone['sheets'])).'.';

            return null;
        }
        $columns = $zone['sheets'][$sheet];
        $unique = $op['unique'] ?? null;
        $needed = array_filter([
            'unique' => $unique,
            'value_column' => $unique ? null : ($op['value_column'] ?? ''),
            'label_column' => $unique ? null : ($op['label_column'] ?? $op['value_column'] ?? ''),
            'match_column' => $op['match_column'] ?? null,
            'sort_by' => $op['sort_by'] ?? null,
        ], fn ($value) => $value !== null);
        foreach ($needed as $field => $column) {
            if (! in_array($column, $columns, true)) {
                $this->problems[] = "{$label}: {$field} \"{$column}\" isn't a column of {$zone['name']} › {$sheet} (".implode(', ', $columns).').';
            }
        }
        $answer = $op['match_answer'] ?? null;
        if ($answer !== null && $this->find($answer) === null) {
            $this->problems[] = "{$label}: match_answer \"{$answer}\" isn't a question.";
        }
        if ($answer === null && isset($op['match_column'])) {
            $this->problems[] = "{$label}: match_column needs match_answer.";
        }
        if ($this->problems) {
            return null;
        }

        // the link as pages/zone-choices.js writes it; the {question} placeholder stays for the form to fill
        $params = ['sheet='.self::encode($sheet)];
        if ($answer !== null) {
            $params[] = 'search={'.$answer.'}';
            if (isset($op['match_column'])) {
                $params[] = 'column='.self::encode($op['match_column']);
            }
        }
        if (isset($op['sort_by'])) {
            $params[] = 'sort_by='.self::encode($op['sort_by']);
            $params[] = 'sort_order='.(($op['order'] ?? 'asc') === 'desc' ? 'desc' : 'asc');
        }
        if ((int) ($op['limit'] ?? 0) > 0) {
            $params[] = 'limit='.(int) $op['limit'];
        }
        if ($unique) {
            $params[] = 'distinct='.self::encode($unique);
        }

        $choicesByUrl = [
            'url' => $zone['url'].'?'.implode('&', $params),
            'path' => $unique ? 'values' : '',
            'valueName' => $unique ? '' : $op['value_column'],
            'titleName' => $unique ? '' : ($op['label_column'] ?? $op['value_column']),
        ];
        $this->replace($op['name'], [...$element, 'choicesByUrl' => $choicesByUrl]);

        return ['op' => 'update_question', 'name' => $op['name'], 'patch' => ['choicesByUrl' => $choicesByUrl]];
    }

    private function stopZone(array $op, string $label): ?array
    {
        $element = $this->element($op['name'] ?? null, $label);
        if ($element === null) {
            return null;
        }
        unset($element['choicesByUrl']);
        $this->replace($op['name'], $element);

        return ['op' => 'update_question', 'name' => $op['name'], 'patch' => ['choicesByUrl' => null]];
    }

    /** A value in a link's query, as encodeURIComponent writes it. */
    private static function encode(string $value): string
    {
        return strtr(rawurlencode($value), ['%21' => '!', '%2A' => '*', '%27' => "'", '%28' => '(', '%29' => ')']);
    }

    /**
     * A new question or panel's JSON: a known type, a new name, known properties (and a panel's own elements, in turn).
     *
     * @param  array<string, mixed>  $spec
     */
    private function validElement(array $spec, string $label): bool
    {
        $type = $spec['type'] ?? null;
        $name = $spec['name'] ?? null;
        if (! is_string($type) || ! in_array($type, $this->catalogue->elementTypes(), true)) {
            $this->problems[] = "{$label}: \"".(is_string($type) ? $type : '').'" isn\'t a question type. Types: '.implode(', ', $this->catalogue->elementTypes()).'.';

            return false;
        }
        if (! is_string($name) || $name === '') {
            $this->problems[] = "{$label}: the new {$type} needs a name.";

            return false;
        }
        if ($this->find($name) !== null || $this->pageIndex($name) !== null) {
            $this->problems[] = "{$label}: \"{$name}\" already exists; give it a new name.";

            return false;
        }

        $before = count($this->problems);
        $this->validKeys($spec, $type, $label, ['type', 'name', 'elements', 'templateElements']);
        $this->gate($type, $spec, $label);
        foreach (['elements', 'templateElements'] as $key) {
            foreach ((array) ($spec[$key] ?? []) as $child) {
                if (is_array($child)) {
                    $this->validElement($child, $label);
                }
            }
        }

        return count($this->problems) === $before;
    }

    /**
     * A patch: a non-empty object of the type's own properties with values they take.
     *
     * @param  list<string>  $skip
     */
    private function validPatch(mixed $patch, string $type, string $label, array $skip = []): bool
    {
        if (! is_array($patch) || $patch === [] || array_is_list($patch)) {
            $this->problems[] = "{$label}: patch must be an object with at least one property.";

            return false;
        }
        $before = count($this->problems);
        $this->validKeys($patch, $type, $label, $skip);

        return count($this->problems) === $before;
    }

    /**
     * Each key a property of the type, each value one it takes (a choice from its list, a boolean, a number), input mask
     * settings that match the mask, and conditions that name questions that exist.
     *
     * @param  array<string, mixed>  $json
     * @param  list<string>  $skip
     */
    private function validKeys(array $json, string $type, string $label, array $skip = []): void
    {
        $names = $this->catalogue->names($type);
        foreach ($json as $key => $value) {
            if (in_array($key, $skip, true) || ($value === null && in_array($key, $names, true))) {
                continue;
            }
            if (in_array($key, self::NEVER, true)) {
                $this->problems[] = "{$label}: don't set {$key}; files are always uploaded.";

                continue;
            }
            if (! in_array($key, $names, true)) {
                $this->problems[] = "{$label}: {$type} has no property \"{$key}\"".($key === 'inputMask' ? '; input masks are maskType with maskSettings' : '').'. Call describe_type("'.$type.'").';

                continue;
            }

            if ($key === 'choices' && is_array($value)) {
                $this->builtInItems($value, "{$label}: {$type}.{$key}");
            }

            $prop = $this->catalogue->property($type, $key);
            if ($prop === null) {
                continue;
            }
            $this->validValue($prop, $value, "{$label}: {$type}.{$key}");
            if (in_array($prop['type'] ?? null, ['condition', 'expression'], true) && is_string($value)) {
                $this->validExpression($value, "{$label}: {$type}.{$key}");
            }
            if (! empty($prop['nested']['classes']) && is_array($value)) {
                $by = $prop['nested']['by'] ?? null;
                $props = $prop['nested']['classes'][$json[$by] ?? ''] ?? null;
                if ($props === null) {
                    $this->problems[] = "{$label}: {$key} needs {$by} set to one of ".implode('|', array_keys($prop['nested']['classes'])).'.';

                    continue;
                }
                $known = array_column($props, null, 'name');
                foreach ($value as $nestedKey => $nestedValue) {
                    if (! isset($known[$nestedKey])) {
                        $this->problems[] = "{$label}: {$key} for {$by} \"{$json[$by]}\" has no \"{$nestedKey}\" (".implode(', ', array_keys($known)).').';
                    } else {
                        $this->validValue($known[$nestedKey], $nestedValue, "{$label}: {$key}.{$nestedKey}");
                    }
                }
            }
        }
    }

    /** Choice texts SurveyJS has built-in items for, and the property that turns each on. */
    const BUILT_IN_ITEMS = [
        'other' => 'showOtherItem', 'other (describe)' => 'showOtherItem', 'other (please specify)' => 'showOtherItem', 'others' => 'showOtherItem',
        'none' => 'showNoneItem', 'none of the above' => 'showNoneItem', 'n/a' => 'showNoneItem',
        'all' => 'showSelectAllItem', 'select all' => 'showSelectAllItem', 'all of the above' => 'showSelectAllItem',
    ];

    /**
     * No plain choice for what SurveyJS has a built-in item for ("Other" with its own box to describe it, "None",
     * "Select all").
     *
     * @param  array<int, mixed>  $choices
     */
    private function builtInItems(array $choices, string $where): void
    {
        foreach ($choices as $choice) {
            $text = is_array($choice) ? ($choice['text'] ?? $choice['value'] ?? null) : $choice;
            $text = is_array($text) ? ($text['default'] ?? reset($text)) : $text;
            $property = is_scalar($text) ? (self::BUILT_IN_ITEMS[mb_strtolower(trim((string) $text))] ?? null) : null;
            if ($property !== null) {
                $this->problems[] = "{$where}: \"{$text}\" is a built-in item: drop the choice and set {$property}: true".($property === 'showOtherItem' ? ' (otherText words it).' : '.');
            }
        }
    }

    /** A value the property takes. */
    private function validValue(array $prop, mixed $value, string $where): void
    {
        $choices = $prop['choices'] ?? null;
        if (is_array($choices) && $choices !== [] && is_scalar($value) && ! in_array($value, $choices, false)) {
            $this->problems[] = "{$where}: \"".var_export($value, true).'" isn\'t one of '.implode('|', array_map('strval', $choices)).'.';
        } elseif (($prop['type'] ?? null) === 'boolean' && ! is_bool($value)) {
            $this->problems[] = "{$where} must be true or false.";
        } elseif (($prop['type'] ?? null) === 'number' && ! is_numeric($value)) {
            $this->problems[] = "{$where} must be a number.";
        }
    }

    /** Every {name} the expression uses is a question (or one of SurveyJS's own names). */
    private function validExpression(string $expression, string $where): void
    {
        preg_match_all('/\{([^{}]+)\}/', $expression, $matches);
        $calculated = array_column((array) ($this->content['calculatedValues'] ?? []), 'name');
        foreach ($matches[1] as $reference) {
            $name = trim(preg_split('/[.\[]/', trim($reference))[0]);
            if ($name === '' || str_starts_with($name, '$') || in_array(mb_strtolower($name), self::EXPRESSION_PREFIXES, true) || in_array($name, $calculated, true)) {
                continue;
            }
            if ($this->find($name) === null) {
                $this->problems[] = "{$where}: {{$name}} isn't a question (yet). Add it earlier in the same list, or use an existing name.";
            }
        }
    }

    /**
     * The look-up-first rule: a custom type, or an input mask, only after describe_type gave it in this run.
     *
     * @param  array<string, mixed>  $json
     */
    private function gate(string $type, array $json, string $label): void
    {
        if (in_array($type, self::LOOK_UP_FIRST, true) && ! in_array($type, $this->described, true)) {
            $this->problems[] = "{$label}: call describe_type(\"{$type}\") before using {$type}.";
        }
        if ((isset($json['maskType']) || isset($json['maskSettings'])) && ! in_array($type, $this->described, true)) {
            $this->problems[] = "{$label}: call describe_type(\"{$type}\") before setting an input mask.";
        }
    }

    /** The upload a name (or hash) refers to, or one already given by its address. */
    private function upload(string $reference): ?array
    {
        foreach ($this->uploads as $upload) {
            if ($reference === $upload['hash'] || $reference === $upload['url'] || mb_strtolower($reference) === mb_strtolower($upload['name'])) {
                return $upload;
            }
        }

        return null;
    }

    /**
     * Where a question goes: an existing page (page_name) or panel (panel_name), as ['kind', 'name', 'elements'].
     *
     * @return array{kind: string, name: string, elements: list<array<string, mixed>>}|null
     */
    private function container(array $op, string $label): ?array
    {
        if (is_string($op['panel_name'] ?? null)) {
            $panel = $this->find($op['panel_name']);
            if ($panel === null || ! array_key_exists('elements', $panel) && ($panel['type'] ?? null) !== 'panel') {
                $this->problems[] = "{$label}: no panel \"{$op['panel_name']}\".";

                return null;
            }

            return ['kind' => 'panel', 'name' => $op['panel_name'], 'elements' => array_values((array) ($panel['elements'] ?? []))];
        }

        $name = $op['page_name'] ?? null;
        if (! is_string($name) && count($this->pages) === 1) {
            $name = $this->pages[0]['name'] ?? null;
        }
        $index = is_string($name) ? $this->pageIndex($name) : null;
        if ($index === null) {
            $this->problems[] = "{$label}: no page \"".($name ?? '').'". Pages: '.(implode(', ', array_column($this->pages, 'name')) ?: 'none; add one with add_page').'.';

            return null;
        }

        return ['kind' => 'page', 'name' => $name, 'elements' => array_values((array) ($this->pages[$index]['elements'] ?? []))];
    }

    /** The op naming the container it goes to (a form's only page, when it named none). */
    private function placed(array $op, array $container): array
    {
        return $container['kind'] === 'page' ? [...$op, 'page_name' => $container['name']] : $op;
    }

    /** Puts a container's elements back. */
    private function store(array $container): void
    {
        if ($container['kind'] === 'page') {
            $this->pages[$this->pageIndex($container['name'])]['elements'] = $container['elements'];
        } else {
            $this->replace($container['name'], [...$this->find($container['name']), 'elements' => $container['elements']]);
        }
    }

    /**
     * The index before_/after_ names, or null for the end (a problem when the name isn't there).
     *
     * @param  list<array<string, mixed>>  $items
     */
    private function position(array $items, array $op, string $kind, string $label): ?int
    {
        $names = array_column($items, 'name');
        foreach (['before' => 0, 'after' => 1] as $side => $offset) {
            $name = $op["{$side}_{$kind}_name"] ?? null;
            if ($name === null) {
                continue;
            }
            $at = array_search($name, $names, true);
            if ($at === false) {
                $this->problems[] = "{$label}: {$side}_{$kind}_name \"{$name}\" isn't there.";

                return null;
            }

            return $at + $offset;
        }

        return null;
    }

    /** An existing question or panel by name (a problem when there's none). */
    private function element(mixed $name, string $label): ?array
    {
        $element = is_string($name) ? $this->find($name) : null;
        if ($element === null) {
            $this->problems[] = "{$label}: no question \"".(is_string($name) ? $name : '').'".';
        }

        return $element;
    }

    /** An existing page's index by name (a problem when there's none). */
    private function page(mixed $name, string $label): ?int
    {
        $index = is_string($name) ? $this->pageIndex($name) : null;
        if ($index === null) {
            $this->problems[] = "{$label}: no page \"".(is_string($name) ? $name : '').'".';
        }

        return $index;
    }

    private function pageIndex(string $name): ?int
    {
        foreach ($this->pages as $index => $page) {
            if (($page['name'] ?? null) === $name) {
                return $index;
            }
        }

        return null;
    }

    /** A question or panel anywhere in the form, by name. */
    private function find(string $name): ?array
    {
        $found = null;
        $walk = function (array $elements) use (&$walk, &$found, $name): void {
            foreach ($elements as $element) {
                if ($found !== null || ! is_array($element)) {
                    continue;
                }
                if (($element['name'] ?? null) === $name) {
                    $found = $element;

                    return;
                }
                $walk((array) ($element['elements'] ?? []));
                $walk((array) ($element['templateElements'] ?? []));
            }
        };
        foreach ($this->pages as $page) {
            $walk((array) ($page['elements'] ?? []));
        }

        return $found;
    }

    /** Replaces a question or panel by name (null removes it). */
    private function replace(string $name, ?array $with): void
    {
        $walk = function (array $elements) use (&$walk, $name, $with): array {
            $out = [];
            foreach ($elements as $element) {
                if (is_array($element) && ($element['name'] ?? null) === $name) {
                    if ($with !== null) {
                        $out[] = $with;
                    }

                    continue;
                }
                if (is_array($element)) {
                    foreach (['elements', 'templateElements'] as $key) {
                        if (isset($element[$key]) && is_array($element[$key])) {
                            $element[$key] = $walk($element[$key]);
                        }
                    }
                }
                $out[] = $element;
            }

            return $out;
        };
        foreach ($this->pages as $index => $page) {
            $this->pages[$index]['elements'] = $walk((array) ($page['elements'] ?? []));
        }
    }

    /**
     * The op with only its own fields.
     *
     * @param  list<string>  $keys
     */
    private function only(array $op, array $keys): array
    {
        return array_intersect_key($op, array_flip($keys));
    }
}
