<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Form;
use App\Models\Report;
use App\Policies\Concerns\ChecksWorkspaceRole;
use App\Support\Analytics\ChartInput;
use App\Support\Analytics\ChartRules;
use App\Support\Analytics\Questions;
use App\Support\Reports\Document;
use App\Support\Reports\Look;
use App\Support\Reports\Queries;
use App\Support\Reports\ReportData;
use App\Support\SubmissionFilters;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ReportEditorController
 *
 * A report's draft, in the editor (a studio: the forms, queries and outline on the left, the sections in the middle,
 * the selected section, chart or form's settings on the right): its sections (a title, text and charts beside or under
 * it), each typed in place and saved as it's typed (inline, no reload); adding, duplicating, reordering and removing
 * them; the charts in a section (Visualize's chart fields, of one of the report's forms), their visual switched on the
 * card; Publish (the draft becomes what readers see, with its query answers as the editor's browser worked them out)
 * and Discard (the draft goes back to what's published); and the PDF's design, saved apart from the draft.
 */
class ReportEditorController extends Controller
{
    use ChecksWorkspaceRole;

    /** The editor. */
    public function edit(Request $request, Report $report): View
    {
        Gate::authorize('update', $report);

        $this->report = $report;
        $this->document = $report->draftDocument();
        $this->forms = ReportData::forms($report);
        $this->summaries = ReportData::summaries($this->document, $this->forms);
        $this->unpublished = $report->hasUnpublishedChanges();
        $this->canDelete = Gate::allows('delete', $report);
        $this->dataUrl = route('reports.data', $report);
        $user = $request->user();
        $this->addableForms = Form::query()->archived(false)
            ->unless($this->managesWorkspace($user), fn (Builder $query) => $query->visibleTo($user))
            ->whereNotIn('forms.id', $this->forms->pluck('id'))
            ->orderBy('title')
            ->pluck('title', 'hash');
        // each form's chart and filter panels, and its place in the report's colours
        $this->panels = $this->forms->values()->mapWithKeys(fn (Form $form, int $index) => [$form->hash => [
            'chartable' => ReportData::chartable($form),
            'groupable' => ReportData::groupable($form),
            'visuals' => ReportData::questionVisuals($form),
            'fields' => ReportData::fields($form),
            'filters' => ReportData::filters($form),
            'filterLines' => SubmissionFilters::describe(ReportData::filters($form), ReportData::fields($form)),
            'colour' => $index % 8 + 1,
        ]]);

        return view('app.reports.edit', $this->data);
    }

    /**
     * The draft as readers will see it, before it's published (the reading page, marked as a preview), its text's live
     * numbers worked out as on the reading page.
     */
    public function preview(Report $report): View
    {
        Gate::authorize('update', $report);

        $this->report = $report;
        $this->document = $report->draftDocument();
        $this->forms = ReportData::forms($report);
        $this->summaries = ReportData::summaries($this->document, $this->forms);
        $this->canEdit = true;
        $this->canDelete = Gate::allows('delete', $report);
        $this->answers = null;
        $this->dataUrl = Queries::asked($this->document) ? route('reports.data', $report) : null;
        $this->previewing = true;

        return view('app.reports.show', $this->data);
    }

    /**
     * Adds a section, untitled and empty: after the given one, or at the end. The studio draws it at once and names it
     * itself (id: 8 hex characters not yet used), saving it in the background (inline=1: no redirect).
     */
    public function storeSection(Request $request, Report $report): JsonResponse
    {
        Gate::authorize('update', $report);
        $data = $this->section($request);
        $id = $request->validate(['id' => ['nullable', 'string', 'regex:/^[a-f0-9]{8}$/']])['id'] ?? null;
        $document = $report->draftDocument();
        $this->roomForSection($document);
        if ($id && (Document::find($document, $id) || Document::findChart($document, $id))) {
            throw ValidationException::withMessages(['id' => __('That section is already in the report.')]);
        }

        $section = ['id' => $id ?? Document::id(), 'title' => $data['title'] ?? '', 'body' => $data['body'] ?? '', 'charts' => []];
        $after = Document::find($document, (string) $request->input('after'));
        array_splice($document['sections'], $after ? $after[0] + 1 : count($document['sections']), 0, [$section]);

        if ($request->boolean('inline')) {
            $report->draft = $document;
            $report->save();

            return $this->jsonSuccess('');
        }

        return $this->saved($report, $document, __('Section added'), $section['id']);
    }

    /**
     * Changes a section's title or text (either, or both). Typed in the editor (inline=1), it saves without leaving
     * the page.
     */
    public function updateSection(Request $request, Report $report, string $section): JsonResponse
    {
        Gate::authorize('update', $report);
        $data = $this->section($request);
        $document = $report->draftDocument();
        [$index] = Document::find($document, $section) ?? abort(404);
        $document['sections'][$index] = [...$document['sections'][$index], ...$data];

        if ($request->boolean('inline')) {
            $report->draft = $document;
            $report->save();

            return $this->jsonSuccess('');
        }

        return $this->saved($report, $document, __('Section updated'), $section);
    }

    /** Duplicates a section, text and charts, right after it. */
    public function duplicateSection(Report $report, string $section): JsonResponse
    {
        Gate::authorize('update', $report);
        $document = $report->draftDocument();
        [$index, $found] = Document::find($document, $section) ?? abort(404);
        $this->roomForSection($document);

        $copy = [...$found, 'id' => Document::id(), 'charts' => array_map(fn (array $chart) => [...$chart, 'id' => Document::id()], $found['charts'])];
        array_splice($document['sections'], $index + 1, 0, [$copy]);

        return $this->saved($report, $document, __('Section duplicated'), $copy['id']);
    }

    /** Puts the sections in the order given (their ids, as dragged in the outline or on the canvas). */
    public function orderSections(Request $request, Report $report): JsonResponse
    {
        Gate::authorize('update', $report);
        $ids = $request->validate(['sections' => ['required', 'array'], 'sections.*' => ['string']])['sections'];
        $document = $report->draftDocument();
        $byId = collect($document['sections'])->keyBy('id');
        if (count($ids) !== $byId->count() || $byId->keys()->diff($ids)->isNotEmpty()) {
            throw ValidationException::withMessages(['sections' => __('The report changed meanwhile; reload the page.')]);
        }
        $document['sections'] = array_map(fn (string $id) => $byId[$id], array_values($ids));

        // dragged in the studio (inline=1): already in place there
        if ($request->boolean('inline')) {
            $report->draft = $document;
            $report->save();

            return $this->jsonSuccess('');
        }

        return $this->saved($report, $document, __('Sections reordered'), $request->input('selected'));
    }

    /** Removes a section and its charts from the draft. */
    public function destroySection(Report $report, string $section): JsonResponse
    {
        Gate::authorize('update', $report);
        $document = $report->draftDocument();
        [$index] = Document::find($document, $section) ?? abort(404);
        array_splice($document['sections'], $index, 1);

        return $this->saved($report, $document, __('Section removed'), $document['sections'][max(0, $index - 1)]['id'] ?? null);
    }

    /** Adds a chart of one of the report's forms to the end of a section. */
    public function storeChart(Request $request, Report $report, string $section): JsonResponse
    {
        Gate::authorize('update', $report);
        $document = $report->draftDocument();
        [$index, $found] = Document::find($document, $section) ?? abort(404);
        if (count($found['charts']) >= Document::MAX_CHARTS) {
            throw ValidationException::withMessages(['question' => __('A section holds at most :count charts.', ['count' => Document::MAX_CHARTS])]);
        }
        $form = $this->reportForm($request, $report);

        $chart = ['id' => Document::id(), 'form' => $form->hash, ...$this->chart($request, $form)];
        $document['sections'][$index]['charts'][] = $chart;

        return $this->saved($report, $document, __('Chart added'), 'chart-'.$chart['id']);
    }

    /** Changes a chart's question, rules or title (its form stays). */
    public function updateChart(Request $request, Report $report, string $chart): JsonResponse
    {
        Gate::authorize('update', $report);
        $document = $report->draftDocument();
        [$index, $place] = Document::findChart($document, $chart) ?? abort(404);
        $form = $this->chartForm($report, $document['sections'][$index]['charts'][$place]);

        $document['sections'][$index]['charts'][$place] = ['id' => $chart, 'form' => $form->hash, ...$this->chart($request, $form)];

        return $this->saved($report, $document, __('Chart updated'), 'chart-'.$chart);
    }

    /** Keeps the visual a chart was switched to on its card (one it can take); saves without leaving the page. */
    public function chartVisual(Request $request, Report $report, string $chart): JsonResponse
    {
        Gate::authorize('update', $report);
        $visual = $request->validate(['visual' => ['required', 'string', 'max:20']])['visual'];
        $document = $report->draftDocument();
        [$index, $place] = Document::findChart($document, $chart) ?? abort(404);
        $found = $document['sections'][$index]['charts'][$place];
        $questions = Questions::from($this->chartForm($report, $found)->content);

        $rules = $found['kind'] === 'grouped'
            ? ChartRules::cleanGrouped([...$found['rules'], 'visual' => $visual], $questions)
            : ChartRules::clean([...$found['rules'], 'visual' => $visual], $questions);
        if (! $rules || ($rules['visual'] ?? null) !== $visual) {
            throw ValidationException::withMessages(['visual' => __('This chart can\'t be shown that way.')]);
        }
        $document['sections'][$index]['charts'][$place]['rules'] = $rules;
        $report->draft = $document;
        $report->save();

        return $this->jsonSuccess('');
    }

    /** Moves a chart one place back or forward in its section. */
    public function moveChart(Request $request, Report $report, string $chart): JsonResponse
    {
        Gate::authorize('update', $report);
        $step = $request->validate(['direction' => ['required', 'in:up,down']])['direction'] === 'up' ? -1 : 1;
        $document = $report->draftDocument();
        [$index, $place] = Document::findChart($document, $chart) ?? abort(404);
        $document['sections'][$index]['charts'] = self::swap($document['sections'][$index]['charts'], $place, $place + $step);

        return $this->saved($report, $document, __('Chart moved'), 'chart-'.$chart);
    }

    /** Removes a chart from its section. */
    public function destroyChart(Report $report, string $chart): JsonResponse
    {
        Gate::authorize('update', $report);
        $document = $report->draftDocument();
        [$index, $place] = Document::findChart($document, $chart) ?? abort(404);
        array_splice($document['sections'][$index]['charts'], $place, 1);

        return $this->saved($report, $document, __('Chart removed'), $document['sections'][$index]['id']);
    }

    /**
     * Publishes the draft: readers see it from now on, and the public link shows the query answers posted with it
     * (worked out by the editor's browser, as the editor showed them).
     */
    public function publish(Request $request, Report $report): JsonResponse
    {
        Gate::authorize('update', $report);
        $answers = json_decode((string) $request->input('answers', ''), true);
        $document = $report->draftDocument();

        $report->content = $document;
        $report->answers = Queries::keep($answers, $document);
        $report->published_at = now();
        $report->save();
        // from the studio (inline=1) the editor stays open; its Publish comes to rest
        if (! $request->boolean('inline')) {
            $this->redirect = route('reports.show', $report);
        }

        return $this->jsonSuccess(__(':title published', ['title' => $report->title]));
    }

    /**
     * Saves the PDF's design (the Design panel: accent and cover pattern) and returns it complete. It isn't part of the
     * draft, so the next PDF downloaded uses it at once, published or not; the panel stays as it is.
     */
    public function updateLook(Request $request, Report $report): JsonResponse
    {
        Gate::authorize('update', $report);
        $report->look = Look::fromInput($request->validate(Look::rules()));
        $report->save();
        $this->look = Look::of($report);

        return $this->jsonSuccess(__('Design saved'));
    }

    /** Throws the draft's changes away: it goes back to what's published. */
    public function discard(Report $report): JsonResponse
    {
        Gate::authorize('update', $report);
        abort_unless($report->published_at, 404);
        $report->draft = $report->publishedDocument();
        $report->save();
        $this->redirect = route('reports.edit', $report);

        return $this->jsonSuccess(__('Changes discarded'));
    }

    /**
     * A section's title and text from the request, those sent only.
     *
     * @return array{title?: string, body?: string}
     */
    private function section(Request $request): array
    {
        $data = $request->validate([
            'title' => ['sometimes', 'nullable', 'string', 'max:'.Document::TITLE_MAX],
            'body' => ['sometimes', 'nullable', 'string', 'max:'.Document::BODY_MAX],
        ]);

        return array_map(fn (?string $value) => trim(str_replace("\r\n", "\n", (string) $value)), $data);
    }

    /**
     * Refuses another section once the report holds the most it can.
     *
     * @param  array{sections: list<array<string, mixed>>}  $document
     */
    private function roomForSection(array $document): void
    {
        if (count($document['sections']) >= Document::MAX_SECTIONS) {
            throw ValidationException::withMessages(['title' => __('A report holds at most :count sections.', ['count' => Document::MAX_SECTIONS])]);
        }
    }

    /** The report form a new chart is of (?form=hash). */
    private function reportForm(Request $request, Report $report): Form
    {
        $form = ReportData::forms($report)->get((string) $request->input('form'));
        if (! $form) {
            throw ValidationException::withMessages(['question' => __('Pick one of the report\'s forms.')]);
        }

        return $form;
    }

    /**
     * The form a chart in the draft is of, while it's still in the report.
     *
     * @param  array<string, mixed>  $chart
     */
    private function chartForm(Report $report, array $chart): Form
    {
        return ReportData::forms($report)->get($chart['form'])
            ?? throw ValidationException::withMessages(['question' => __('This chart\'s form is no longer in the report; remove the chart.')]);
    }

    /**
     * A chart's kind, title and rules, cleaned against the form's questions; files, signatures and free text aren't
     * charted in reports (ReportData::UNCHARTED).
     *
     * @return array{kind: string, title: string, rules: array<string, mixed>}
     */
    private function chart(Request $request, Form $form): array
    {
        $chart = ChartInput::validated($request, Questions::from($form->content));
        if ($chart['kind'] === 'question' && ! isset(ReportData::chartable($form)[$chart['rules']['question']])) {
            throw ValidationException::withMessages(['question' => __('Pick a question this form can chart.')]);
        }

        return ['kind' => $chart['kind'], 'title' => (string) $chart['title'], 'rules' => $chart['rules']];
    }

    /**
     * The list with two places swapped (unchanged when the second is out of range).
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private static function swap(array $items, int $from, int $to): array
    {
        if ($to < 0 || $to >= count($items)) {
            return $items;
        }
        [$items[$from], $items[$to]] = [$items[$to], $items[$from]];

        return $items;
    }

    /** Saves the draft and comes back to the editor, with the given section (or chart-{id}) selected. */
    private function saved(Report $report, array $document, string $message, ?string $selected = null): JsonResponse
    {
        $report->draft = $document;
        $report->save();
        $this->redirect = route('reports.edit', $report).($selected ? '#'.(str_starts_with($selected, 'chart-') ? $selected : 'section-'.$selected) : '');

        return $this->jsonSuccess($message);
    }

    /** Registers the editor routes (inside the reports prefix). */
    public static function routes(): void
    {
        Route::get('/{report}/edit', [self::class, 'edit'])->name('reports.edit');
        Route::get('/{report}/preview', [self::class, 'preview'])->name('reports.preview');
        Route::post('/{report}/sections', [self::class, 'storeSection'])->name('reports.sections.store');
        Route::post('/{report}/sections/order', [self::class, 'orderSections'])->name('reports.sections.order');
        Route::post('/{report}/sections/{section}', [self::class, 'updateSection'])->name('reports.sections.update');
        Route::post('/{report}/sections/{section}/duplicate', [self::class, 'duplicateSection'])->name('reports.sections.duplicate');
        Route::post('/{report}/sections/{section}/delete', [self::class, 'destroySection'])->name('reports.sections.destroy');
        Route::post('/{report}/sections/{section}/charts', [self::class, 'storeChart'])->name('reports.charts.store');
        Route::post('/{report}/charts/{chart}', [self::class, 'updateChart'])->name('reports.charts.update');
        Route::post('/{report}/charts/{chart}/visual', [self::class, 'chartVisual'])->name('reports.charts.visual');
        Route::post('/{report}/charts/{chart}/move', [self::class, 'moveChart'])->name('reports.charts.move');
        Route::post('/{report}/charts/{chart}/delete', [self::class, 'destroyChart'])->name('reports.charts.destroy');
        Route::post('/{report}/publish', [self::class, 'publish'])->name('reports.publish');
        Route::post('/{report}/discard', [self::class, 'discard'])->name('reports.discard');
        Route::post('/{report}/look', [self::class, 'updateLook'])->name('reports.look');
    }
}
