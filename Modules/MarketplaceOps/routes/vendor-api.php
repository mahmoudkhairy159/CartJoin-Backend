<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\MarketplaceOps\App\Http\Controllers\Vendor\OperationsController as C;
use Modules\Vendor\App\Http\Middleware\ResolveVendorTenantMiddleware;

Route::prefix('api/vendor/v1/marketplace-operations')->middleware(['api', ResolveVendorTenantMiddleware::class])->name('vendor-api.marketplace-operations.')->controller(C::class)->group(function (): void {
    Route::get('summary', 'summary')->name('summary');
    Route::get('queues/{key}', 'queue')->name('queue');
    Route::get('policies', 'policies')->name('policies');
    Route::get('policies/current', 'currentPolicy')->name('current-policy');
    Route::post('policies/accept', 'accept')->name('accept');
    Route::get('cases', 'index')->name('index');
    Route::get('cases/{id}', 'show')->whereNumber('id')->name('show');
    Route::get('cases/{id}/events', 'events')->whereNumber('id')->name('events');
    Route::post('cases/{id}/responses', 'respond')->whereNumber('id')->name('respond');
});
