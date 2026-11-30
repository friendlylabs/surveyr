<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\App\ZoneChangesController;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V2\ZoneResource;
use App\Models\User;
use App\Models\Zone;
use App\Models\ZoneChange;
use App\Models\ZoneRow;
use App\Support\Api\Abilities;
use App\Support\Api\TokenAccess;
use App\Support\Audit;
use App\Support\Zones\ZoneChanges;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Route;

/**
 * ZonesController
 *
 * Zones on the API. Reading (zones:read): the workspace's zones, one zone with its sheets and columns, a sheet's rows
 * (cells by column key, in sheet order), and the changes saved after a version. Changing (zones:write): a batch of ops
 * in the zone editor's own format (ZoneChanges: set, insertRows, deleteRows, moveRows, the column ops and the sheet
 * ops), applied in order; an op whose cell changed since the client read it (its `previous` no longer matches), or
 * whose row or column is gone, is left out and reported back, and the rest apply under the zone's next version.
 */
#[Group('Zones', 'Reading zones, their sheets and rows, and changing them.', weight: 4)]
class ZonesController extends Controller
{
    /** Most zones or rows on a page. */
    const MAX_PER_PAGE = 500;

    /** Takes what the token may reach. */
    public function __construct(private TokenAccess $access) {}

    /**
     * List zones.
     *
     * The most recently changed first.
     *
     * @queryParam per_page integer Zones on a page, 1 to 500. Example: 25
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate(['per_page' => ['sometimes', 'integer', 'between:1,'.self::MAX_PER_PAGE]]);

        return ZoneResource::collection(Zone::query()->latest('updated_at')->paginate($request->integer('per_page', 25))->withQueryString());
    }

    /**
     * Get a zone.
     *
     * With its sheets, each sheet's columns and how many rows it has.
     */
    public function show(Zone $zone): ZoneResource
    {
        return new ZoneResource($zone->load(['sheets' => fn ($query) => $query->withCount('rows')]));
    }

    /**
     * List a sheet's rows.
     *
     * In sheet order, each with its id, place and cells by column key (empty cells left out). The zone's `version`
     * comes with them.
     *
     * @queryParam per_page integer Rows on a page, 1 to 500. Example: 100
     */
    public function rows(Request $request, Zone $zone, string $sheet): JsonResponse
    {
        $request->validate(['per_page' => ['sometimes', 'integer', 'between:1,'.self::MAX_PER_PAGE]]);
        $sheet = $zone->sheets()->where('hash', $sheet)->firstOrFail();

        $rows = $sheet->rows()->paginate($request->integer('per_page', 100))->withQueryString()
            ->through(fn (ZoneRow $row) => ['id' => $row->hash, 'position' => $row->position, 'cells' => (object) ($row->cells ?? [])]);

        return response()->json([...$rows->toArray(), 'version' => $zone->version]);
    }

    /**
     * List changes since a version.
     *
     * The batches saved after `since`, oldest first, with their ops. `reload: true` instead when they're no longer all
     * kept: read the zone again.
     *
     * @queryParam since integer The version the client has. Example: 12
     */
    public function changes(Request $request, Zone $zone): JsonResponse
    {
        $since = max(0, $request->integer('since'));
        $version = $zone->version;
        if ($since >= $version) {
            return response()->json(['version' => $version, 'changes' => []]);
        }

        $limit = ZoneChangesController::MAX_BATCHES;
        $changes = ZoneChange::query()->where('zone_id', $zone->id)->where('version', '>', $since)
            ->orderBy('version')->limit($limit + 1)->get(['version', 'ops', 'created_at']);
        if ($changes->count() > $limit || $changes->first()?->version !== $since + 1 || $changes->last()?->version !== $version) {
            return response()->json(['version' => $version, 'reload' => true]);
        }

        return response()->json([
            'version' => $version,
            'changes' => $changes->map(fn (ZoneChange $change) => ['version' => $change->version, 'ops' => $change->ops, 'saved_at' => $change->created_at?->toIso8601String()]),
        ]);
    }

    /**
     * Change a zone.
     *
     * Applies a batch of ops (`{ops: [...]}`, each naming its sheet by id), in the zone editor's own format. Answers
     * the new version, how many applied, and the ops left out with why: `conflict` (the cell changed since it was read;
     * `current` is its value now), `gone` or `invalid`. A malformed batch is refused whole.
     */
    public function applyChanges(Request $request, Zone $zone): JsonResponse
    {
        $owner = $request->user();
        abort_unless($this->access->can($owner, 'update', $zone), 403, __('You can\'t change this zone.'));

        $result = (new ZoneChanges($zone, $owner instanceof User ? $owner : null))->apply($request->input('ops'));
        if ($result['applied'] > 0) {
            Audit::recordOnce('zone.changed', $zone);
        }

        return response()->json($result);
    }

    /** Registers the routes. */
    public static function routes(): void
    {
        Route::middleware('abilities:'.Abilities::ZONES_READ)->group(function () {
            Route::get('/zones', [self::class, 'index'])->name('zones.index');
            Route::get('/zones/{zone}', [self::class, 'show'])->name('zones.show');
            Route::get('/zones/{zone}/sheets/{sheet}/rows', [self::class, 'rows'])->name('zones.rows');
            Route::get('/zones/{zone}/changes', [self::class, 'changes'])->name('zones.changes');
        });
        Route::post('/zones/{zone}/changes', [self::class, 'applyChanges'])->middleware('abilities:'.Abilities::ZONES_WRITE)->name('zones.changes.store');
    }
}
