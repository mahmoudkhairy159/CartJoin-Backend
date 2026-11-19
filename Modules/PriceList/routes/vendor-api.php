<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\PriceList\App\Http\Controllers\Vendor\VendorPriceListAgreementController;
use Modules\Vendor\App\Http\Middleware\ResolveVendorTenantMiddleware;

Route::prefix('v1/price-list-agreements')->name('vendor-api.price-list-agreements.')
    ->middleware([ResolveVendorTenantMiddleware::class, 'auth:vendor-api'])
    ->controller(VendorPriceListAgreementController::class)->group(function (): void {
        Route::get('/', 'index')->middleware('vendorPermission:price-list-agreements.show')->name('index');
        Route::post('/{id}/{decision}', 'decide')->whereNumber('id')->whereIn('decision', ['approve', 'decline'])
            ->middleware('vendorPermission:price-list-agreements.decide')->name('decide');
    });
