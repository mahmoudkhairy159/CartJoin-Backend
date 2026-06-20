<?php

use Illuminate\Support\Facades\Route;
use Modules\PriceList\Http\Controllers\PriceListController;

Route::middleware(['auth:sanctum'])->prefix('v1')->group(function () {
    Route::apiResource('pricelists', PriceListController::class)->names('pricelist');
});
