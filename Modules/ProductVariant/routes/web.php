<?php

use Illuminate\Support\Facades\Route;
use Modules\ProductVariant\Http\Controllers\ProductVariantController;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::resource('productvariants', ProductVariantController::class)->names('productvariant');
});
