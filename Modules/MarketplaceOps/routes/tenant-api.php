<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\MarketplaceOps\App\Http\Controllers\Tenant\OperationsController as C;

Route::prefix('api/tenant/v1/marketplace-operations')->middleware('api')->name('tenant-api.marketplace-operations.')->controller(C::class)->group(function (): void {
    Route::get('summary', 'summary')->name('summary');
    Route::get('queues/{key}', 'queue')->name('queue');
    Route::get('policies', 'policies')->name('policies');
    Route::get('policies/current', 'currentPolicy')->name('current-policy');
    Route::post('policies', 'publish')->name('publish');
    Route::get('reviewers', 'reviewers')->name('reviewers');
    Route::get('participants', 'participants')->name('participants');
    Route::get('cases', 'index')->name('index');
    Route::post('cases', 'store')->name('store');
    Route::get('cases/{id}', 'show')->whereNumber('id')->name('show');
    Route::get('cases/{id}/events', 'events')->whereNumber('id')->name('events');
    Route::post('cases/{id}/review', 'review')->whereNumber('id')->name('review');
    Route::put('cases/{id}/assignment', 'assign')->whereNumber('id')->name('assign');
});
