<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Form;
use App\Models\Report;
use App\Policies\Concerns\ChecksWorkspaceRole;
use App\Support\Reports\Document;
use App\Support\Reports\Queries;
use App\Support\Reports\ReportData;
use App\Support\SubmissionFilters;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;

/**
 * ReportFormsController
 *
 * What a report draws on: its forms (adding one the user can see, renaming it for SurveyQL, its filters, taking it
 * out), its named SurveyQL expressions, and the data its queries run on in the reader's browser: each form's
 * definition and its filtered responses' answers, for those who can read the report.
 */
class ReportFormsController extends Controller
{
    use ChecksWorkspaceRole;

    /** Most responses per form sent for the queries to run on. */
    const DATA_LIMIT = 20000;

    /** Adds a form, named after its title for SurveyQL. */
    public function store(Request $request, Report $report): JsonResponse
    {
        Gate::authorize('update', $report);
        $hash = $request->validate(['form' => ['required', 'string']])['form'];
        $form = Form::query()->archived(false)->where('hash', $hash)->first();
        if (! $form || ! Gate::allows('view', $form)) {
            throw ValidationException::withMessages(['form' => __('Pick a form you can see.')]);
        }
        $forms = $report->forms;
        if ($forms->contains('id', $form->id)) {
            throw ValidationException::withMessages(['form' => __(':title is already in this report.', ['title' => $form->title])]);
        }
        if ($forms->count() >= Report::MAX_FORMS) {
            throw ValidationException::withMessages(['form' => __('A report draws on at most :count forms.', ['count' => Report::MAX_FORMS])]);
        }

        $report->forms()->attach($form->id, [
            'alias' => Queries::alias($form->title, $forms->pluck('pivot.alias')->all()),
            'position' => (int) $forms->max('pivot.position') + 1,
        ]);
        $report->touch();
        $this->redirect = route('reports.edit', $report);

        return $this->jsonSuccess(__(':title added', ['title' => $form->title]));
    }

    /** Changes a form's SurveyQL name, or its filters (posted as JSON, as the filter panel builds them). */
    public function update(Request $request, Report $report, string $form): JsonResponse
    {
        Gate::authorize('update', $report);
        $source = ReportData::forms($report)->get($form) ?? abort(404);
        $data = $request->validate([
            'alias' => ['sometimes', 'required', 'string', 'max:40'],
            'filters' => ['sometimes', 'nullable', 'string', 'max:20000'],
        ]);

        $changes = [];
        if (array_key_exists('alias', $data)) {
            $alias = trim($data['alias']);
            if (! Queries::validName($alias)) {
                throw ValidationException::withMessages(['alias' => __('Use letters, digits and _, starting with a letter; SurveyQL\'s own words can\'t be used.')]);
            }
            $taken = $report->forms->reject(fn (Form $other) => $other->is($source))->pluck('pivot.alias')->map(fn (string $name) => strtolower($name));
            $named = collect($report->queryList())->pluck('name')->map(fn (string $name) => strtolower($name));
            if ($taken->contains(strtolower($alias)) || $named->contains(strtolower($alias))) {
                throw ValidationException::withMessages(['alias' => __('Another form or query has that name.')]);
            }
            $changes['alias'] = $alias;
        }
        if (array_key_exists('filters', $data)) {
            $filters = SubmissionFilters::normalise(json_decode((string) $data['filters'], true), ReportData::fields($source));
            $changes['filters'] = SubmissionFilters::count($filters) ? $filters : null;
        }

        $report->forms()->updateExistingPivot($source->id, $changes);
        $report->touch();
        $this->redirect = route('reports.edit', $report);

        return $this->jsonSuccess(array_key_exists('filters', $changes) ? __('Filters applied') : __(':title renamed', ['title' => $source->title]));
    }

    /** Takes a form out of the report; its charts leave the draft with it. */
    public function destroy(Report $report, string $form): JsonResponse
    {
        Gate::authorize('update', $report);
        $source = ReportData::forms($report)->get($form) ?? abort(404);
        if ($report->forms->count() < 2) {
            throw ValidationException::withMessages(['form' => __('A report draws on at least one form.')]);
        }

        $document = $report->draftDocument();
        foreach ($document['sections'] as &$section) {
            $section['charts'] = array_values(array_filter($section['charts'], fn (array $chart) => $chart['form'] !== $source->hash));
        }
        unset($section);
        $report->draft = $document;
        $report->save();
        $report->forms()->detach($source->id);
        $this->redirect = route('reports.edit', $report);

        return $this->jsonSuccess(__(':title taken out', ['title' => $source->title]));
    }

    /** Saves the named SurveyQL expressions (posted as name and svql rows). */
    public function queries(Request $request, Report $report): JsonResponse
    {
        Gate::authorize('update', $report);
        $data = $request->validate([
            'queries' => ['nullable', 'array', 'max:'.Queries::MAX_EXPRESSIONS],
            'queries.*.name' => ['nullable', 'string', 'max:40'],
            'queries.*.svql' => ['nullable', 'string', 'max:'.Queries::MAX_LENGTH],
        ]);

        $aliases = $report->forms->pluck('pivot.alias')->map(fn (string $name) => strtolower($name));
        $rows = array_values(array_filter($data['queries'] ?? [], fn (array $row) => filled($row['name'] ?? null) || filled($row['svql'] ?? null)));
        $names = [];
        foreach ($rows as $index => $row) {
            $name = trim((string) ($row['name'] ?? ''));
            $error = match (true) {
                ! Queries::validName($name) => __('Use letters, digits and _, starting with a letter; SurveyQL\'s own words can\'t be used.'),
                isset($names[strtolower($name)]) || $aliases->contains(strtolower($name)) => __('Another form or query has that name.'),
                blank($row['svql'] ?? null) => __('Write the query.'),
                default => null,
            };
            if ($error) {
                throw ValidationException::withMessages(["queries.$index.name" => $error]);
            }
            $names[strtolower($name)] = true;
        }

        $report->queries = Document::normaliseQueries($rows) ?: null;
        $report->save();
        $this->redirect = route('reports.edit', $report);

        return $this->jsonSuccess(__('Queries saved'));
    }

    /**
     * What the report's queries run on: each form, by its SurveyQL name, with its definition and the answers of its
     * filtered responses (at most DATA_LIMIT, newest first), and the named expressions.
     */
    public function data(Report $report): JsonResponse
    {
        Gate::authorize('view', $report);

        $sources = ReportData::forms($report)->values()->map(function (Form $form) {
            $total = ReportData::query($form)->count();
            $rows = ReportData::query($form)->reorder()->latest('id')->limit(self::DATA_LIMIT)->toBase()->pluck('data')
                ->map(fn (mixed $data) => is_string($data) ? json_decode($data, true) : $data)
                ->filter(fn (mixed $data) => is_array($data))
                ->values();

            return ['name' => $form->pivot->alias, 'title' => $form->title, 'survey' => $form->content, 'data' => $rows, 'total' => $total, 'limited' => $total > self::DATA_LIMIT];
        });

        return response()->json(['sources' => $sources, 'expressions' => $report->queryList()]);
    }

    /** Registers the routes (inside the reports prefix). */
    public static function routes(): void
    {
        Route::get('/{report}/data', [self::class, 'data'])->name('reports.data');
        Route::post('/{report}/forms', [self::class, 'store'])->name('reports.forms.store');
        Route::post('/{report}/forms/{form}', [self::class, 'update'])->name('reports.forms.update');
        Route::post('/{report}/forms/{form}/delete', [self::class, 'destroy'])->name('reports.forms.destroy');
        Route::post('/{report}/queries', [self::class, 'queries'])->name('reports.queries');
    }
}
