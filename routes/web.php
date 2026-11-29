<?php

use App\Http\Controllers\Public\FilesController;
use App\Http\Controllers\Public\FormsController;
use App\Http\Controllers\Public\ReportsController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/app/dashboard');

// forms as respondents reach them
Route::prefix('form')->group(fn () => FormsController::routes());

// reports shared by their public link
Route::prefix('report')->group(fn () => ReportsController::routes());

// legacy's other address for a zone's public link
Route::get('/p/zones/show/{code}', fn (string $code) => redirect()->route('zones.public', ['code' => $code] + request()->query()));

// uploaded files, through short-lived signed URLs only
Route::prefix('files')->group(fn () => FilesController::routes());
