<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Form;
use App\Models\Report;
use App\Policies\Concerns\ChecksWorkspaceRole;
use App\Support\Reports\Queries;
use App\Support\Reports\ReportData;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ReportsController
 *
 * Reports in the current workspace: the list (those the user can read; ReportPolicy), starting one over some forms,
 * reading what's published, renaming and deleting. The draft is edited through ReportEditorController.
 */
class ReportsController extends Controller
{
    use ChecksWorkspaceRole;

    /** Rows per page on the reports list. */
    const PER_PAGE = 20;

    /** The reports the user can read, newest change first. */
    public function index(Request $request): View
    {
        $user = $request->user();
        $readable = Report::query()->unless($this->managesWorkspace($user), fn (Builder $query) => $query->readableBy($user));
        // nothing to filter yet: the list hides its search
        $this->hasReports = (clone $readable)->exists();

        $this->reports = $readable
            ->with(['user', 'forms:id,hash,title'])
            ->when($request->query('q'), fn (Builder $query, string $q) => $query->where('title', 'like', '%'.addcslashes($q, '%_\\').'%'))
            ->latest('updated_at')
            ->paginate(self::PER_PAGE)
            ->withQueryString();
        $this->formOptions = $this->visibleForms($request)->pluck('title', 'hash');

        return view('app.reports.index', $this->data);
    }

    /** Starts a report over the picked forms; its editor opens. */
    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', Report::class);
        $data = $this->validated($request, [
            'forms' => ['required', 'array', 'min:1', 'max:'.Report::MAX_FORMS],
            'forms.*' => ['string', 'distinct'],
        ]);

        $forms = $this->visibleForms($request)->whereIn('hash', $data['forms'])->get()->sortBy(fn (Form $form) => array_search($form->hash, $data['forms'], true));
        if ($forms->count() !== count($data['forms'])) {
            throw ValidationException::withMessages(['forms' => __('Pick forms you can see.')]);
        }

        $report = DB::transaction(function () use ($data, $forms, $request) {
            $report = new Report(['title' => $data['title'], 'description' => $data['description']]);
            $report->user_id = $request->user()->id;
            $report->draft = ['sections' => []];
            $report->save();
            $taken = [];
            foreach ($forms->values() as $position => $form) {
                $alias = Queries::alias($form->title, $taken);
                $taken[] = $alias;
                $report->forms()->attach($form->id, ['alias' => $alias, 'position' => $position]);
            }

            return $report;
        });

        $this->redirect = route('reports.edit', $report);

        return $this->jsonSuccess(__(':title started', ['title' => $report->title]));
    }

    /** What readers see: the published document over each form's filtered responses. */
    public function show(Report $report): View
    {
        Gate::authorize('view', $report);

        $this->report = $report;
        $this->document = $report->publishedDocument();
        $this->forms = ReportData::forms($report);
        $this->summaries = $this->document ? ReportData::summaries($this->document, $this->forms) : [];
        $this->canEdit = Gate::allows('update', $report);
        $this->canDelete = Gate::allows('delete', $report);
        $this->answers = null;
        $this->dataUrl = $this->document && Queries::asked($this->document) ? route('reports.data', $report) : null;

        return view('app.reports.show', $this->data);
    }

    /** Renames the report or changes its description (Details, on the reports list). */
    public function update(Request $request, Report $report): JsonResponse
    {
        Gate::authorize('update', $report);
        $report->update($this->validated($request));
        $this->redirect = route('reports');

        return $this->jsonSuccess(__(':title updated', ['title' => $report->title]));
    }

    /** Deletes the report; its forms and responses stay. */
    public function destroy(Report $report): JsonResponse
    {
        Gate::authorize('delete', $report);
        $report->delete();
        $this->redirect = route('reports');

        return $this->jsonSuccess(__(':title deleted', ['title' => $report->title]));
    }

    /**
     * The title and description from the request, with any further fields the given rules check.
     *
     * @param  array<string, mixed>  $more
     * @return array<string, mixed>
     */
    private function validated(Request $request, array $more = []): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:300'],
            ...$more,
        ]);

        return [...$data, 'title' => trim($data['title']), 'description' => filled($data['description'] ?? null) ? trim($data['description']) : null];
    }

    /** The active forms the user can see (every one, for the workspace's managers), by title. */
    private function visibleForms(Request $request): Builder
    {
        return Form::query()->archived(false)
            ->unless($this->managesWorkspace($request->user()), fn (Builder $query) => $query->visibleTo($request->user()))
            ->orderBy('title');
    }

    /** Registers the report routes (inside the reports prefix). */
    public static function routes(): void
    {
        Route::get('/', [self::class, 'index'])->name('reports');
        Route::post('/', [self::class, 'store'])->name('reports.store');
        Route::get('/{report}', [self::class, 'show'])->name('reports.show');
        Route::post('/{report}', [self::class, 'update'])->name('reports.update');
        Route::post('/{report}/delete', [self::class, 'destroy'])->name('reports.destroy');
    }
}
