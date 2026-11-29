<?php

namespace App\Support\Analytics;

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * ChartInput
 *
 * A chart's fields as the add and edit panels post them (resources/views/app/responses/visualize/partials/chart-fields),
 * validated and cleaned into a kind, a title and rules (ChartRules). Used by Visualize and by the reports.
 */
class ChartInput
{
    /**
     * The chart's fields from the request: its rules cleaned against the form's questions, and an optional title.
     *
     * @param  list<Question>  $questions
     * @return array{kind: string, title: ?string, rules: array<string, mixed>}
     *
     * @throws ValidationException when the question can't be charted
     */
    public static function validated(Request $request, array $questions): array
    {
        $kind = $request->input('kind') === 'grouped' ? 'grouped' : 'question';
        $data = $request->validate([
            'question' => [$kind === 'question' ? 'required' : 'nullable', 'string'],
            'label' => [$kind === 'grouped' ? 'required' : 'nullable', 'string'],
            'mode' => ['nullable', 'in:numbers,split'],
            'series' => ['nullable', 'array', 'max:'.ChartRules::MAX_SERIES],
            'series.*.question' => ['nullable', 'string'],
            'series.*.aggregate' => ['nullable', 'string'],
            'split' => ['nullable', 'string'],
            'colour' => ['nullable', 'string'],
            'caption' => ['nullable', 'string'],
            'visual' => ['nullable', 'string'],
            'sort' => ['nullable', 'string'],
            'limit' => ['nullable', 'integer', 'min:0', 'max:'.ChartRules::MAX_LIMIT],
            'title' => ['nullable', 'string', 'max:160'],
        ]);

        if ($kind === 'grouped') {
            $label = collect($questions)->first(fn ($question) => $question->name() === $data['label']);
            if (! $label || ! ChartRules::labels($label)) {
                throw ValidationException::withMessages(['label' => __('Pick a question whose answers can group the responses.')]);
            }
            $rules = ChartRules::cleanGrouped($data, $questions);
            if (! $rules) {
                throw ValidationException::withMessages([($data['mode'] ?? 'numbers') === 'split' ? 'split' : 'series' => ($data['mode'] ?? 'numbers') === 'split'
                    ? __('Pick a choice question to split each group by, other than the one that groups them.')
                    : __('Pick at least one number question to work out per group.')]);
            }
        } else {
            $rules = ChartRules::clean($data, $questions);
            if (! $rules) {
                throw ValidationException::withMessages(['question' => __('Pick a question this form can chart.')]);
            }
        }

        return ['kind' => $kind, 'title' => filled($data['title'] ?? null) ? trim($data['title']) : null, 'rules' => $rules];
    }
}
