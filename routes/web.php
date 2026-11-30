<?php

use App\Http\Controllers\Public\FilesController;
use App\Http\Controllers\Public\FormAssetsController;
use App\Http\Controllers\Public\FormsController;
use App\Http\Controllers\Public\ReportsController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/app/dashboard');

// a form's images first: their address sits under the form's
Route::prefix('form')->group(fn () => FormAssetsController::routes());
Route::prefix('form')->group(fn () => FormsController::routes());
Route::prefix('report')->group(fn () => ReportsController::routes());
Route::prefix('files')->group(fn () => FilesController::routes());
