<?php

use Illuminate\Support\Facades\Route;
use Modules\MarketplaceOperations\Http\Controllers\MarketplaceOperationsController;

Route::middleware(['auth:sanctum'])->prefix('v1')->group(function () {
    Route::apiResource('marketplaceoperations', MarketplaceOperationsController::class)->names('marketplaceoperations');
});
