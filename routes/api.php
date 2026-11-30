<?php

/**
 * API routes: no session or cookies. Prefixed /api, with the api middleware (AppServiceProvider::routesRegistrar).
 */

use App\Http\Controllers\Public\ZonesController;

// zones' public links
ZonesController::routes();
