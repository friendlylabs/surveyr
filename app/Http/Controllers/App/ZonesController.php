<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Zone;
use App\Models\ZoneSheet;
use App\Support\Audit;
use App\Support\Zones\ZoneFeed;
use App\Support\Zones\ZoneReferences;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * ZonesController
 *
 * The workspace's zones: the list, starting one (with an empty first sheet), opening it, changing its name,
 * description and public link, and deleting it. Access follows ZonePolicy; the link itself is Public\ZonesController.
 */
class ZonesController extends Controller
{
    /** Rows per page on the zones list. */
    const PER_PAGE = 20;

    /** The zones, last changed first, with their sheet and row counts. */
    public function index(Request $request): View
    {
        $this->zones = Zone::query()->with(['user', 'editors'])
            ->withCount(['sheets', 'rows', 'formReferences as forms_count' => fn ($query) => $query->select(DB::raw('count(distinct form_id)'))])
            ->when($request->query('q'), fn ($query, string $q) => $query->where('name', 'like', '%'.addcslashes($q, '%_\\').'%'))
            ->latest('updated_at')
            ->paginate(self::PER_PAGE)
            ->withQueryString();
        // nothing to filter yet: the list hides its search
        $this->hasZones = Zone::query()->exists();

        return view('app.zones.index', $this->data);
    }

    /** Starts a zone with one empty sheet and opens it. */
    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', Zone::class);

        $data = $this->validated($request);
        $zone = DB::transaction(function () use ($request, $data) {
            $zone = new Zone($data);
            $zone->user_id = $request->user()->id;
            $zone->save();
            $zone->sheets()->create(['name' => ZoneSheet::DEFAULT_NAME, 'columns' => []]);

            return $zone;
        });
        Audit::record('zone.created', $zone);
        $this->redirect = route('zones.show', $zone);

        return $this->jsonSuccess(__(':name created', ['name' => $zone->name]));
    }

    /** The zone, every sheet of it, run in the browser by the sheet library (resources/js/zones/index.js). */
    public function show(Request $request, Zone $zone): View
    {
        Gate::authorize('view', $zone);

        $this->zone = $zone->load('user');
        $this->canEdit = Gate::allows('update', $zone);
        $this->canManage = Gate::allows('manage', $zone);
        $sheets = $zone->sheets()->get();
        $this->usage = ZoneReferences::usage($zone);
        // the whole zone goes to the browser, where the sheet library runs it; only its changes come back
        $this->workbook = [
            'sheets' => $sheets->map(fn ($sheet) => [
                'hash' => $sheet->hash,
                'name' => $sheet->name,
                'position' => $sheet->position,
                'columns' => $sheet->columns ?? [],
                'frozenColumns' => $sheet->frozen_columns,
                // a plain cursor, not models: a 50,000-row sheet reads in well under a second this way
                'rows' => $sheet->rows()->toBase()->select(['hash', 'position', 'cells'])->cursor()
                    ->map(fn (object $row) => ['hash' => $row->hash, 'position' => (float) $row->position, 'cells' => (object) (json_decode($row->cells, true) ?: [])])
                    ->values()->all(),
            ]),
            'active' => ($sheets->firstWhere('hash', $request->query('sheet')) ?? $sheets->first())?->hash,
            'readOnly' => ! $this->canEdit,
            // the forms reading the zone, so a rename, hide or delete that breaks them asks first
            'usage' => $this->usage,
            'version' => $zone->version,
            'changesUrl' => route('zones.changes', $zone),
            'fileName' => Str::slug($zone->name) ?: 'zone',
        ];

        return view('app.zones.show', $this->data);
    }

    /** Changes the name and description, and (for its owner and the managers) whether the public link is on. */
    public function update(Request $request, Zone $zone): JsonResponse
    {
        Gate::authorize('update', $zone);

        $data = $this->validated($request);
        if ($request->boolean('has_public_link') && Gate::allows('manage', $zone)) {
            $data['is_public'] = $request->boolean('is_public');
        }
        $zone->fill($data);
        if ($zone->isDirty()) {
            $zone->version++;
            $zone->save();
            Audit::record('zone.updated', $zone, Audit::changes($zone, ['name', 'description', 'is_public']));
        }
        if (! $zone->is_public) {
            ZoneFeed::forget($zone);
        }
        $this->redirect = route('zones.show', $zone);

        return $this->jsonSuccess(__(':name updated', ['name' => $zone->name]));
    }

    /** Deletes the zone, its sheets and rows, and its published file. */
    public function destroy(Zone $zone): JsonResponse
    {
        Gate::authorize('delete', $zone);

        $zone->delete();
        ZoneFeed::forget($zone);
        Audit::record('zone.deleted', $zone);
        $this->redirect = route('zones');

        return $this->jsonSuccess(__(':name deleted', ['name' => $zone->name]));
    }

    /**
     * The zone's name and description from the request.
     *
     * @return array{name: string, description: ?string}
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        return [
            'name' => trim($data['name']),
            'description' => filled($data['description'] ?? null) ? trim($data['description']) : null,
        ];
    }

    /** Registers the routes (inside the zones prefix). */
    public static function routes(): void
    {
        Route::get('/', [self::class, 'index'])->name('zones');
        Route::post('/', [self::class, 'store'])->name('zones.store');
        Route::get('/{zone}', [self::class, 'show'])->name('zones.show');
        Route::post('/{zone}', [self::class, 'update'])->name('zones.update');
        Route::post('/{zone}/delete', [self::class, 'destroy'])->name('zones.destroy');
    }
}
