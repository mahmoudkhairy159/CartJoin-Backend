<?php

use Illuminate\Support\Facades\Route;
use Modules\RecommendationEngine\Http\Controllers\RecommendationEngineController;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::resource('recommendationengines', RecommendationEngineController::class)->names('recommendationengine');
});
