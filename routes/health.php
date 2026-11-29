<?php

use App\Http\Controllers\HealthController;
use App\Http\Controllers\MetricsController;
use App\Http\Middleware\RejectExternalMetrics;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Operational routes (no session, no Inertia, no CSRF)
|--------------------------------------------------------------------------
|
| Loaded by bootstrap/app.php outside the "web" group so probes stay cheap.
| /health is public because the deploy pipeline calls it over HTTPS; /metrics
| is internal-only and is also denied by the edge nginx.
|
*/

Route::get('/health', HealthController::class)->name('health');
Route::get('/api/health', HealthController::class)->name('api.health');

Route::get('/metrics', MetricsController::class)
    ->middleware(RejectExternalMetrics::class)
    ->name('metrics');
