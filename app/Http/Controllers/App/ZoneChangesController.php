<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Zone;
use App\Models\ZoneChange;
use App\Support\Audit;
use App\Support\Zones\ZoneChanges;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

/**
 * ZoneChangesController
 *
 * Saving a zone as it's edited in the browser (resources/js/zones/index.js, the sheet library's workbook): a batch of ops,
 * sheet ops and cell ops alike, goes in (ZoneChanges checks and applies it), and the batches saved after a version
 * come out, so each editor's page takes in the others' edits. Saving follows ZonePolicy@update, reading
 * ZonePolicy@view.
 */
class ZoneChangesController extends Controller
{
    /** Most batches one read returns; a page further behind loads the zone again. */
    const MAX_BATCHES = 200;

    /** Saves a batch: {ops}; answers the zone's version and the ops that couldn't apply. */
    public function store(Request $request, Zone $zone): JsonResponse
    {
        Gate::authorize('update', $zone);

        $result = (new ZoneChanges($zone, $request->user()))->apply($request->input('ops'));
        if ($result['applied'] > 0) {
            Audit::recordOnce('zone.changed', $zone);
        }

        return response()->json($result);
    }

    /** The batches saved after ?since={version}, oldest first; `reload` when they're no longer all kept. */
    public function index(Request $request, Zone $zone): JsonResponse
    {
        Gate::authorize('view', $zone);

        $since = max(0, (int) $request->query('since'));
        $version = (int) $zone->fresh()->version;
        if ($since >= $version) {
            return response()->json(['version' => $version, 'changes' => []]);
        }

        $changes = ZoneChange::query()->where('zone_id', $zone->id)->where('version', '>', $since)
            ->orderBy('version')->limit(self::MAX_BATCHES + 1)->get(['version', 'ops']);
        // a gap (the zone changed outside the sheet, or batches were pruned) or too many: load the zone again
        if ($changes->count() > self::MAX_BATCHES || $changes->first()?->version !== $since + 1 || $changes->last()?->version !== $version) {
            return response()->json(['version' => $version, 'reload' => true]);
        }

        return response()->json([
            'version' => $version,
            'changes' => $changes->map(fn (ZoneChange $change) => ['version' => $change->version, 'ops' => $change->ops]),
        ]);
    }

    /** Registers the routes (inside the zones prefix). */
    public static function routes(): void
    {
        Route::get('/{zone}/changes', [self::class, 'index'])->name('zones.changes');
        Route::post('/{zone}/changes', [self::class, 'store'])->name('zones.changes.store');
    }
}
