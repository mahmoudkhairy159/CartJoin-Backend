<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\PriceList\App\Http\Controllers\Tenant\ContractCatalogController;
use Modules\PriceList\App\Http\Controllers\Tenant\VendorPriceListAgreementController;

Route::middleware('auth:tenant-api')->group(function (): void {
    Route::prefix('pricing-contracts')->name('pricing-contracts.')->controller(ContractCatalogController::class)->group(function (): void {
        Route::get('/', 'index')->middleware('tenantPermission:price_lists.show')->name('index');
        Route::post('/{kind}', 'store')->whereIn('kind', ['companies', 'locations', 'channels', 'memberships', 'assortment'])
            ->middleware('tenantPermission:price_lists.manage_contracts')->name('store');
        Route::delete('/{kind}/{id}', 'destroy')->whereIn('kind', ['memberships', 'assortment'])->whereNumber('id')
            ->middleware('tenantPermission:price_lists.manage_contracts')->name('destroy');
    });
    Route::prefix('price-lists/{id}/vendor-agreements')->name('price-lists.vendor-agreements.')
        ->where(['id' => '[0-9]+'])->controller(VendorPriceListAgreementController::class)->group(function (): void {
            Route::get('/', 'index')->middleware('tenantPermission:price_lists.show')->name('index');
            Route::post('/', 'store')->middleware('tenantPermission:price_lists.manage_contracts')->name('store');
        });
});
