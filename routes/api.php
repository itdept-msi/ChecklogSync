<?php

use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

// These endpoints are consumed by the same-origin dashboard and use the web session.
Route::middleware(['web', 'auth'])->group(function () {
    Route::get('/status', [DashboardController::class, 'status']);
    Route::get('/logs', [DashboardController::class, 'logs']);
    Route::post('/sync', [DashboardController::class, 'sync']);
    Route::get('/settings/schedule', [DashboardController::class, 'scheduleSettings']);
    Route::put('/settings/schedule', [DashboardController::class, 'updateScheduleSettings']);
});
