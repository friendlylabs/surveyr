<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Zone;
use App\Support\Zones\ZoneFeed;
use App\Support\Zones\ZoneQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Route;

/**
 * ZonesController
 *
 * A zone's public link, which forms use for their choices (SurveyJS choicesByUrl) and the mobile app downloads for
 * offline use: no sign-in, legacy's url and answers (ZoneQuery), by the zone's hash or, for legacy links, md5 of its
 * old id. Served from the published file (ZoneFeed), with an ETag so unchanged data answers 304.
 */
class ZonesController extends Controller
{
    /** Seconds browsers and proxies may keep an answer. */
    const MAX_AGE = 60;

    /** The zone's data, as the query asks. */
    public function show(Request $request, string $code): JsonResponse|Response
    {
        $zone = Zone::findByCode($code);
        if (! $zone || ! $zone->is_public) {
            return ZoneQuery::error(__('Zone not found'), 404);
        }

        $etag = md5($zone->hash.'|'.$zone->version.'|'.$request->getQueryString());
        $notModified = response()->noContent()->setEtag($etag)->setPublic()->setMaxAge(self::MAX_AGE);
        if ($notModified->isNotModified($request)) {
            return $notModified;
        }

        $response = (new ZoneQuery(ZoneFeed::data($zone), $zone->name))->answer($request);

        // only answers worth keeping are cacheable: an unknown sheet may be added a minute later
        return $response->isSuccessful() ? $response->setEtag($etag)->setPublic()->setMaxAge(self::MAX_AGE) : $response;
    }

    /** Registers the routes (inside the api prefix). */
    public static function routes(): void
    {
        Route::get('/zones/show/{code}', [self::class, 'show'])->name('zones.public')->middleware('throttle:zones');
    }
}
