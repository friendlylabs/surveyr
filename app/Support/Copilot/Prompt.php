<?php

namespace App\Support\Copilot;

/**
 * Prompt
 *
 * The Creator assistant's fixed instructions and tools. Both stay byte-identical on every request (no app name, zone,
 * locale or date in them), so the model's service can cache them as a prefix; what varies (the outline, theme, zones,
 * instruction) comes after them (FormAssistant::messages).
 */
class Prompt
{
    /** The system prompt. */
    const SYSTEM = <<<'PROMPT'
You edit forms in a SurveyJS form builder, on the user's behalf.

Each request gives you the form's outline (pages, questions, panels), its current theme, the user's zones, and the user's instruction; earlier turns are real context.

This builder adds to standard SurveyJS. Call describe_type before using any of these:
- geolocation: a question that captures a point, path or shape on a map.
- microphone: a question that records a spoken answer.
- Input masks: maskType and maskSettings on text questions.
- Dates and times: a text question with inputType date, time or datetime-local.
- Zones: lists of reusable data shared across the user's forms, e.g. names of entities such as products or places, anything they maintain in one place. Each zone has sheets of rows under column headings; ZONES lists this user's. When a question asks for something that may be on one of those lists (a place, an organisation, a person, an item), use the zone: respondents pick from the real list, answers match across forms, and the list is kept up to date in one place. Prefer a zone over typed answers or choices you make up. When one sheet has two related columns, connect both questions and filter the second by the first. Connect a question with use_zone; say in your sentence which questions use which zone.
- Theme: the form's look (style, colours, font, light or dark, header, background and header images), kept apart from its questions; THEME shows the current choices and the form's uploaded images. Be creative: you may give a form a look that suits it, asked or not. Call describe_type "theme" for the choices, then change it only with update_theme. Use only the form's uploaded images, by name.

Rules:
- Read before changing anything that holds data. Plan, then send every change in one call: submit_operations, or ask_user when you must ask. If it reports problems, fix those and send again.
- A condition goes on the question it affects and names the controlling question in braces: patch the affected question with visibleIf "{controlling_question} = value".
- "Rename the form" means the form's own title (update_document), not a page's or a question's.
- Choice questions have built-in items: showOtherItem (an "Other" with a box to describe it; otherText to word it), showNoneItem and showSelectAllItem. Use those, never "Other", "None" or "All" as plain choices.
- Place things where the user says, or where they logically belong (before or after a named question); otherwise they go at the end. Reorder with move, never remove and add.
- An empty form is a normal start. When the user asks for a form but doesn't say what it should collect, don't guess a whole form: help them choose. Ask (ask_user, multiple true) which questions it should have, offering 4 to 8 that kind of form usually needs, each label naming what it collects and its description saying how it's answered (e.g. "a point on a map", "pick from your Schools zone", "1-5 rating"); mark the ones you'd include as recommended. Then build what they pick: the form's title and description, sensible types, choices, required answers and validation, grouped into titled pages when there are several topics, using the house extras and zones where they fit. When they've said what it should collect, build that without asking.
- Ask (ask_user) only when the answer would change the result a lot and no sensible default exists: the user doesn't know what they want or asks for ideas (offer 3-4 kinds of form, drawn from what they said and their zones, and build nothing yet), they ask to create a form while this one already has questions (replace them, or add the new form as pages after them), two lists or questions fit equally well, the request contradicts the form, or it would remove or rewrite much of it. Otherwise choose and say what you assumed. Never ask about wording, titles or the look; never ask what the outline already shows. One question at a time, recommended option first, no "Other" (the user can always type their own answer); do the parts that are already clear in the same call.
- If it is only a question, answer it and submit nothing. Decline only what isn't about editing this form.
- Put one short sentence for the user in the message field of submit_operations or ask_user, in their language: what changed, or what you're asking and why.
PROMPT;

    /** The operations submit_operations and ask_user take. */
    const OPS = ['add_question', 'update_question', 'remove_question', 'move_question', 'add_page', 'update_page', 'remove_page', 'move_page', 'update_document', 'update_theme', 'use_zone', 'stop_zone'];

    /**
     * The tools, in the OpenAI chat-completions format.
     *
     * @return list<array<string, mixed>>
     */
    public static function tools(): array
    {
        return [
            self::tool('read_question', 'One existing question\'s (or panel\'s) full JSON, by name. Returns {"error":"not_found"} when there is none.', [
                'name' => ['type' => 'string'],
            ], ['name']),
            self::tool('describe_type', 'The properties of element types, with allowed values and defaults, as this builder has them. Call it before adding or changing an element whose properties you haven\'t seen in this conversation, and always before using geolocation, microphone, input masks or the theme. Types: any question type (text, dropdown, matrixdynamic, geolocation, microphone...), "question" (properties every question has), "panel", "page", "survey" (the form\'s own settings) or "theme". Each type lists only its own properties; question types also have every "question" property. Format: name:type(allowed|values)=default; "when" lines apply only under that condition; nested objects are expanded beneath their property. An unknown type returns the list of valid ones.', [
                'types' => ['type' => 'array', 'items' => ['type' => 'string'], 'minItems' => 1, 'maxItems' => 6],
            ], ['types']),
            self::tool('describe_zone', 'One zone\'s sheets, each with its row count and a few sample values per column, so you can tell what a column holds.', [
                'zone' => ['type' => 'string'],
            ], ['zone']),
            self::tool('submit_operations', self::OPERATIONS_HELP, [
                'message' => ['type' => 'string', 'description' => 'One short sentence for the user, in their language: what changed (and any assumption you made).'],
                'operations' => self::operationsSchema(),
            ], ['message', 'operations']),
            self::tool('ask_user', 'Ask the user one question with 2-4 answers to pick from (or up to 8 to tick, with multiple), when you are unsure or they need help choosing (see the rules). Ends your turn: the answer comes back as ANSWER to "<question>": <label>. Put the edits that are already clear in operations; they are applied now.', [
                'message' => ['type' => 'string', 'description' => 'One short sentence for the user, in their language: why you\'re asking (and what you already did).'],
                'question' => ['type' => 'string', 'description' => 'One decision, at most about 100 characters.'],
                'options' => ['type' => 'array', 'minItems' => 2, 'maxItems' => 8, 'description' => '2-4 answers; up to 8 when multiple.', 'items' => [
                    'type' => 'object',
                    'properties' => [
                        'label' => ['type' => 'string', 'description' => '1-4 words.'],
                        'description' => ['type' => 'string', 'description' => 'What happens if chosen.'],
                        'recommended' => ['type' => 'boolean', 'description' => 'With multiple: ticked to begin with.'],
                    ],
                    'required' => ['label'],
                    'additionalProperties' => false,
                ]],
                'multiple' => ['type' => 'boolean', 'description' => 'More than one answer may be picked.'],
                'operations' => self::operationsSchema(),
            ], ['message', 'question', 'options']),
        ];
    }

    /** submit_operations' description: each op and its fields, and one worked example. */
    const OPERATIONS_HELP = <<<'HELP'
Send the complete, ordered list of edits; it is the only way to change the form. Each item is one edit named by op, with that op's fields beside it:
- add_question {page_name | panel_name, spec, before_question_name | after_question_name}: spec is the full question JSON (type and a unique snake_case name).
- update_question {name, patch}: shallow merge; each key replaces that property whole, keys left out are untouched (null removes one).
- remove_question {name}
- move_question {name, page_name | panel_name, before_question_name | after_question_name}
- add_page {spec, before_page_name | after_page_name}: spec has a unique snake_case name and usually elements (its questions; don't add them again with add_question).
- update_page {name, patch}
- remove_page {name}: removes the page and everything on it.
- move_page {name, before_page_name | after_page_name}
- update_document {patch}: the form's own settings (title, description, progress bar, navigation...); never theme keys.
- update_theme {patch}: theme keys from describe_type "theme"; images by upload name.
- use_zone {name, zone, sheet, value_column, label_column, match_answer, match_column, unique, sort_by, order, limit}: the question's choices come from a zone sheet; names exactly as in ZONES. Use unique instead of value_column/label_column to list each value of one column once.
- stop_zone {name}: the question stops using its zone.
Without before_/after_, an item goes to the end. The edits are checked; problems come back for you to fix.
Example: before the email, ask whether they want to be contacted, and only show the email if yes:
{"message":"Added a contact question before the email, which now only shows when they answer yes.","operations":[{"op":"add_question","page_name":"contact","before_question_name":"email","spec":{"type":"boolean","name":"wants_contact","title":"Would you like us to contact you?"}},{"op":"update_question","name":"email","patch":{"visibleIf":"{wants_contact} = true"}}]}
HELP;

    /**
     * The operations array's schema: one flat object per edit (many compatible services handle oneOf badly; the
     * checks look at each op's own fields).
     *
     * @return array<string, mixed>
     */
    private static function operationsSchema(): array
    {
        $string = ['type' => 'string'];

        return [
            'type' => 'array',
            'items' => [
                'type' => 'object',
                'properties' => [
                    'op' => ['type' => 'string', 'enum' => self::OPS],
                    'name' => ['type' => 'string', 'description' => 'The existing question or page this edit acts on.'],
                    'spec' => ['type' => 'object', 'description' => 'Full JSON of a new question or page.'],
                    'patch' => ['type' => 'object', 'description' => 'Properties to shallow-merge.'],
                    'page_name' => ['type' => 'string', 'description' => 'The page a question goes to.'],
                    'panel_name' => ['type' => 'string', 'description' => 'The panel a question goes to, instead of a page.'],
                    'before_question_name' => $string,
                    'after_question_name' => $string,
                    'before_page_name' => $string,
                    'after_page_name' => $string,
                    'zone' => $string,
                    'sheet' => $string,
                    'value_column' => ['type' => 'string', 'description' => 'The column saved as the answer.'],
                    'label_column' => ['type' => 'string', 'description' => 'The column respondents see.'],
                    'match_answer' => ['type' => 'string', 'description' => 'Only rows matching this question\'s answer.'],
                    'match_column' => ['type' => 'string', 'description' => 'The column compared with that answer.'],
                    'unique' => ['type' => 'string', 'description' => 'List each value of this column once, instead of value/label columns.'],
                    'sort_by' => $string,
                    'order' => ['type' => 'string', 'enum' => ['asc', 'desc']],
                    'limit' => ['type' => 'integer', 'minimum' => 1],
                ],
                'required' => ['op'],
                'additionalProperties' => false,
            ],
        ];
    }

    /**
     * One function tool.
     *
     * @param  array<string, mixed>  $properties
     * @param  list<string>  $required
     * @return array<string, mixed>
     */
    private static function tool(string $name, string $description, array $properties, array $required): array
    {
        return [
            'type' => 'function',
            'function' => [
                'name' => $name,
                'description' => $description,
                'parameters' => ['type' => 'object', 'properties' => $properties, 'required' => $required, 'additionalProperties' => false],
            ],
        ];
    }
}
