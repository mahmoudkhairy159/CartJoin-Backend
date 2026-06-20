<?php

use Illuminate\Support\Facades\Route;
use Modules\PriceList\Http\Controllers\PriceListController;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::resource('pricelists', PriceListController::class)->names('pricelist');
});
