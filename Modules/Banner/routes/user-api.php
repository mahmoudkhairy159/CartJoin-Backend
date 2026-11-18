<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Banner\App\Enums\BannerPlacement;
use Modules\Banner\App\Http\Controllers\User\BannerController;

/*
    |--------------------------------------------------------------------------
    | User (Storefront) API Routes — Banner Module
    |--------------------------------------------------------------------------
    | Auth middleware is applied inside the controller constructor to match
    | the Product/Category storefront pattern. The single endpoint returns
    | active banners for a placement on the authenticated tenant.
*/

Route::prefix('v1')->name('user-api.')->group(function () {
    Route::controller(BannerController::class)
        ->prefix('banners')
        ->name('banners.')
        ->group(function () {
            Route::get('/{placement}', 'showByPlacement')
                ->whereIn('placement', BannerPlacement::keys())
                ->name('showByPlacement');
        });
});
