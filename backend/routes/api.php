<?php

use App\Infrastructure\Http\Controllers\ApiDocumentationController;
use App\Infrastructure\Http\Controllers\DailyBalanceController;
use App\Infrastructure\Http\Controllers\HealthController;
use App\Infrastructure\Http\Controllers\LedgerEntryController;
use App\Infrastructure\Http\Controllers\ObservabilityMetricsController;
use Illuminate\Support\Facades\Route;

Route::get('/metrics', ObservabilityMetricsController::class)
    ->name('observability.metrics');

Route::prefix('v1')->group(function (): void {
    Route::get('/health/live', [HealthController::class, 'live'])->name('health.live');
    Route::get('/health/ready', [HealthController::class, 'ready'])->name('health.ready');
    Route::get('/documentacao', [ApiDocumentationController::class, 'show'])
        ->name('api.documentation');
    Route::get('/documentacao/openapi.yaml', [ApiDocumentationController::class, 'openapi'])
        ->name('api.documentation.openapi');

    Route::middleware('oidc')->group(function (): void {
        Route::get('/entries', [LedgerEntryController::class, 'index'])
            ->middleware(['scope:ledger:read', 'throttle:ledger-read'])
            ->name('ledger.entries.index');
        Route::post('/entries', [LedgerEntryController::class, 'store'])
            ->middleware(['scope:ledger:write', 'throttle:ledger-write'])
            ->name('ledger.entries.store');
        Route::get('/daily-balances', [DailyBalanceController::class, 'index'])
            ->middleware(['scope:balances:read', 'throttle:daily-balances'])
            ->name('daily-balances.index');
    });
});
