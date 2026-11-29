<?php

/**
 * API routes: no session or cookies. Prefixed /api, with the api middleware (AppServiceProvider::routesRegistrar).
 */

use App\Http\Controllers\Public\ZonesController;

// zones' public links, as legacy forms and the mobile app call them
ZonesController::routes();
