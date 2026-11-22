<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Search\App\Http\Controllers\User\SearchController;
use Modules\Storefront\App\Http\Middleware\MaintenanceModeMiddleware;

/*
|--------------------------------------------------------------------------
| User (Customer) Search Routes — public, no auth middleware
|--------------------------------------------------------------------------
*/

Route::prefix('v1')->name('user-api.')->group(function () {
    Route::get('search/products', [SearchController::class, 'searchProducts'])
        ->middleware([MaintenanceModeMiddleware::class, 'throttle:90,1'])->name('search.products');
});
