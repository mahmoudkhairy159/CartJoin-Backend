<?php

use Illuminate\Support\Facades\Route;
use Modules\ProductVariant\Http\Controllers\ProductVariantController;

Route::middleware(['auth:sanctum'])->prefix('v1')->group(function () {
    Route::apiResource('productvariants', ProductVariantController::class)->names('productvariant');
});
