<?php

use Illuminate\Support\Facades\Route;
use Modules\ShippingProvider\Http\Controllers\ShippingProviderController;

Route::middleware(['auth:sanctum'])->prefix('v1')->group(function () {
    Route::apiResource('shippingproviders', ShippingProviderController::class)->names('shippingprovider');
});
