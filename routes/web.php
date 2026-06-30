<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect('/dashboard'));

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'store']);
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    // Operator dashboard: live cross-device visibility into the cloud brain.
    Route::get('/dashboard', [DashboardController::class, 'index']);
    Route::get('/dashboard/data', [DashboardController::class, 'data']);

    // Per-board drill-in: ingest/vendor telemetry + activity timeline.
    Route::get('/dashboard/device/{device}', [DashboardController::class, 'detail']);
    Route::get('/dashboard/device/{device}/data', [DashboardController::class, 'deviceData']);
    Route::get('/dashboard/track/{track}/lyrics', [DashboardController::class, 'trackLyrics']);
});
