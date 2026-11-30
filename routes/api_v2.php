<?php

/**
 * The API, version 2: prefixed /api/v2 and named api.v2.*, every route behind a token (auth:sanctum), in that token's
 * workspace, rate limited per token and noted (AppServiceProvider::routesRegistrar). Documented at /docs/api.
 */

use App\Http\Controllers\Api\V2\FormsController;
use App\Http\Controllers\Api\V2\MeController;
use App\Http\Controllers\Api\V2\ResponsesController;
use App\Http\Controllers\Api\V2\SignInController;
use App\Http\Controllers\Api\V2\ZonesController;

MeController::routes();
SignInController::signOutRoutes();
FormsController::routes();
ResponsesController::routes();
ZonesController::routes();
