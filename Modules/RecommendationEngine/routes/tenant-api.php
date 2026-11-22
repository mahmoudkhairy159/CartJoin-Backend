<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\RecommendationEngine\App\Http\Controllers\Tenant\RecommendationController;

/*
    |--------------------------------------------------------------------------
    | Tenant API Routes — RecommendationEngine
    |--------------------------------------------------------------------------
    |
    | Tenant admin curation (pin/exclude) + performance view. Permission
    | middleware is applied per-action in the controller constructor (Banner
    | convention). tenant_id is always resolved from auth context, never body.
    |
*/

Route::prefix('v1')->name('tenant-api.')->middleware('auth:tenant-api')->group(function () {

    Route::controller(RecommendationController::class)
        ->prefix('recommendations')
        ->name('recommendations.')
        ->group(function () {
            Route::get('exclusions', 'listExclusions')->middleware('tenantPermission:recommendations.show')->name('exclusions.index');
            Route::post('exclusions', 'storeExclusion')->middleware('tenantPermission:recommendations.manage')->name('exclusions.store');
            Route::delete('exclusions', 'destroyExclusion')->middleware('tenantPermission:recommendations.manage')->name('exclusions.destroy');

            Route::get('pins', 'listPins')->middleware('tenantPermission:recommendations.show')->name('pins.index');
            Route::post('pins', 'storePin')->middleware('tenantPermission:recommendations.manage')->name('pins.store');
            Route::delete('pins', 'destroyPin')->middleware('tenantPermission:recommendations.manage')->name('pins.destroy');

            Route::get('performance', 'performance')->middleware('tenantPermission:recommendations.show')->name('performance');
        });
});
