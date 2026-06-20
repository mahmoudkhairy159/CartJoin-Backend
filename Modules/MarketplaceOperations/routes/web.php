<?php

use Illuminate\Support\Facades\Route;
use Modules\MarketplaceOperations\Http\Controllers\MarketplaceOperationsController;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::resource('marketplaceoperations', MarketplaceOperationsController::class)->names('marketplaceoperations');
});
