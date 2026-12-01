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

// a demo install (SURVEYR_DEMO) shows the users and settings but changes neither
Route::prefix('users')->middleware(PreventChangesInDemo::class)->group(fn () => UsersController::routes());
Route::prefix('settings')->middleware(PreventChangesInDemo::class)->group(fn () => SettingsController::routes());
Route::prefix('audit')->group(fn () => AuditLogController::routes());
