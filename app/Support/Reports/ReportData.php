<?php

namespace App\Support\Reports;

use App\Models\Form;
use App\Models\Report;
use App\Models\VisualizationChart;
use App\Support\Analytics\Analytics;
use App\Support\Analytics\ChartRules;
use App\Support\Analytics\Question;
use App\Support\Analytics\Questions;
use App\Support\SubmissionFilters;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * ReportData
 *
 * What a report's document shows, worked out on the server: each form's responses (its active ones, through the
 * report's filters for it) and the summary of every chart, counted by App\Support\Analytics in one pass per form, so
 * a report's charts read exactly like the same charts on Visualize. A chart whose form left the report, or whose
 * questions are gone, gets a "missing" card. Free text, files and signatures aren't charted in reports: their
 * answers would show the responses themselves to whoever reads the report.
 */
class ReportData
{
    /** Question kinds a report doesn't chart. */
    const UNCHARTED = ['text', 'file', 'signature', 'location'];

    /**
     * The report's forms, keyed by hash, each with its pivot (alias, filters).
     *
     * @return Collection<string, Form>
     */
    public static function forms(Report $report): Collection
    {
        return $report->forms->keyBy('hash');
    }

    /**
     * The form's filters in the report, complete (SubmissionFilters::normalise against its questions).
     *
     * @return array{from: ?string, to: ?string, rules: list<array{question: string, operator: string, value: mixed}>}
     */
    public static function filters(Form $form): array
    {
        return SubmissionFilters::normalise($form->pivot?->filters, self::fields($form));
    }

    /**
     * The questions a filter rule can use on the form.
     *
     * @return array<string, array{title: string, kind: string, choices: array<string, string>}>
     */
    public static function fields(Form $form): array
    {
        return SubmissionFilters::fieldsFor($form);
    }

    /** The responses the report counts for the form: its active ones, through the report's filters for it. */
    public static function query(Form $form): Builder
    {
        $filters = self::filters($form);

        return $form->submissions()->getQuery()->active()->withAnswers()->tap(fn (Builder $query) => SubmissionFilters::apply($query, $filters));
    }

    /**
     * The questions a report can chart on the form: name => title.
     *
     * @return array<string, string>
     */
    public static function chartable(Form $form): array
    {
        return collect(Questions::from($form->content))
            ->reject(fn (Question $question) => in_array($question->kind, self::UNCHARTED, true))
            ->mapWithKeys(fn (Question $question) => [$question->name() => $question->title()])
            ->all();
    }

    /**
     * The summary of every chart in the document, by chart id; each says which form it's of (form) and how many
     * responses were counted (total).
     *
     * @param  array{sections: list<array<string, mixed>>}  $document
     * @param  Collection<string, Form>  $forms
     * @return array<string, array<string, mixed>>
     */
    public static function summaries(array $document, Collection $forms): array
    {
        $charts = collect($document['sections'])->pluck('charts')->flatten(1);
        $summaries = [];
        foreach ($charts->groupBy('form') as $formHash => $ofForm) {
            $form = $forms->get($formHash);
            if (! $form) {
                foreach ($ofForm as $chart) {
                    $summaries[$chart['id']] = [...Analytics::missing($chart['title'] ?: __('A chart of a form no longer in this report')), 'name' => $chart['id'], 'question' => null, 'form' => $formHash];
                }

                continue;
            }

            $allowed = self::chartable($form);
            $models = $ofForm->map(function (array $chart) use ($allowed) {
                $model = new VisualizationChart(['kind' => $chart['kind'], 'title' => $chart['title'] ?: null, 'rules' => self::usable($chart, $allowed)]);
                $model->hash = $chart['id'];

                return $model;
            });
            foreach (Analytics::summarise($form, self::query($form), $models) as $summary) {
                $summaries[$summary['name']] = [...$summary, 'form' => $formHash];
            }
        }

        return $summaries;
    }

    /**
     * The chart's rules, or none (a missing card) when a question chart's question isn't one a report charts.
     *
     * @param  array<string, mixed>  $chart
     * @param  array<string, string>  $allowed
     * @return array<string, mixed>
     */
    private static function usable(array $chart, array $allowed): array
    {
        if ($chart['kind'] === 'question' && ! isset($allowed[$chart['rules']['question'] ?? ''])) {
            return ['question' => null];
        }

        return $chart['rules'];
    }

    /**
     * Each form's question visuals (what "Show as" offers), for the chart panels.
     *
     * @return array<string, list<string>>
     */
    public static function questionVisuals(Form $form): array
    {
        return collect(Questions::from($form->content))->mapWithKeys(fn (Question $question) => [$question->name() => $question->visuals()])->all();
    }

    /**
     * The grouped chart lists for the form, as ChartRules::groupable gives them.
     *
     * @return array<string, array<string, string>>
     */
    public static function groupable(Form $form): array
    {
        return ChartRules::groupable(Questions::from($form->content));
    }
}
