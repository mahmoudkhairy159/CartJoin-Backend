<?php

declare(strict_types=1);
use Illuminate\Support\Facades\Route;
use Modules\Subscription\App\Http\Controllers\Platform\ApplicationController;
use Modules\Subscription\App\Http\Controllers\Platform\PublicPlanController;

Route::prefix('api/platform/v1')->middleware(['api', 'throttle:60,1'])->name('platform-api.plans.')->group(function (): void {
    Route::get('plans', [PublicPlanController::class, 'index'])->name('index');
});

Route::post('api/platform/v1/merchant-applications', [ApplicationController::class, 'submit'])->middleware(['api', 'throttle:5,1'])->name('platform-api.merchant-applications.submit');

Route::post('api/platform/v1/merchant-applications/status', [ApplicationController::class, 'status'])->middleware(['api', 'throttle:10,1'])->name('platform-api.merchant-applications.status');
