<?php

use Illuminate\Support\Facades\Route;
use Modules\ShippingProvider\Http\Controllers\ShippingProviderController;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::resource('shippingproviders', ShippingProviderController::class)->names('shippingprovider');
});
