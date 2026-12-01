<?php

use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::get('/status', [DashboardController::class, 'status']);
Route::get('/logs', [DashboardController::class, 'logs']);
Route::post('/sync', [DashboardController::class, 'sync']);
Route::get('/settings/schedule', [DashboardController::class, 'scheduleSettings']);
Route::put('/settings/schedule', [DashboardController::class, 'updateScheduleSettings']);
