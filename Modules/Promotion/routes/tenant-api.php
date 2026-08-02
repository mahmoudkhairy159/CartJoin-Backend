<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Promotion\App\Http\Controllers\Tenant\PromotionController;

/*
|--------------------------------------------------------------------------
| Tenant API Routes — Promotion CRUD
|--------------------------------------------------------------------------
|
| Prefix: api/tenant/v1
| Guard:  auth:tenant-api
| Middleware applied at the controller level.
*/

Route::prefix('v1')->name('tenant-api.')->middleware('auth:tenant-api')->group(function () {
    Route::apiResource('promotions', PromotionController::class)->names('promotions');
    Route::post('promotions/{id}/activate', [PromotionController::class, 'activate'])->name('promotions.activate');
});
