<?php

/**
 * Admin routes: the install's administration. Prefixed /admin and named admin.*, with the member middleware and the
 * admin gate (AppServiceProvider::routesRegistrar).
 */

use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\UsersController;
use App\Http\Middleware\PreventChangesInDemo;
use Illuminate\Support\Facades\Route;

Route::prefix('users')->group(fn () => UsersController::routes());
Route::prefix('settings')->middleware(PreventChangesInDemo::class)->group(fn () => SettingsController::routes());
Route::prefix('audit')->group(fn () => AuditLogController::routes());
