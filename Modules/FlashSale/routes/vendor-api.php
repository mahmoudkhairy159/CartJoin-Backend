<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\FlashSale\App\Http\Controllers\Vendor\FlashSaleMarketplaceController;
use Modules\Vendor\App\Http\Middleware\ResolveVendorTenantMiddleware;

Route::prefix('v1/flash-sales')->name('vendor-api.flash-sales.')->middleware(ResolveVendorTenantMiddleware::class)
    ->controller(FlashSaleMarketplaceController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('/{id}/proposals', 'proposals')->whereNumber('id')->name('proposals.index');
        Route::post('/{id}/proposals', 'store')->whereNumber('id')->name('proposals.store');
        Route::delete('/{id}/proposals/{proposalId}', 'withdraw')->whereNumber(['id', 'proposalId'])->name('proposals.withdraw');
        Route::get('/{id}/report', 'report')->whereNumber('id')->name('report');
    });
