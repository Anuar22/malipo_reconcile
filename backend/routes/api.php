<?php

use App\Http\Controllers\Api\V1\BatchIngestionController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\WebhookSimulatorController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/workspaces', [DashboardController::class, 'workspaces']);
    Route::post('/workspaces', [DashboardController::class, 'storeWorkspace']);
    Route::get('/dashboard', [DashboardController::class, 'summary']);
    Route::post('/payment-intents', [DashboardController::class, 'storeIntent']);
    Route::post('/simulator/webhooks', WebhookSimulatorController::class);
    Route::post('/ingest/batch', BatchIngestionController::class);
});
