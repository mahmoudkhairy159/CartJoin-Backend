<?php

use Illuminate\Support\Facades\Route;
use Modules\RecommendationEngine\Http\Controllers\RecommendationEngineController;

Route::middleware(['auth:sanctum'])->prefix('v1')->group(function () {
    Route::apiResource('recommendationengines', RecommendationEngineController::class)->names('recommendationengine');
});
