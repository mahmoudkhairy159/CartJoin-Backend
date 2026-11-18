<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\MarketplaceOps\App\Http\Controllers\Admin\OperationsController as C;

Route::prefix('api/admin/v1/marketplace-operations')->middleware('api')->name('admin-api.marketplace-operations.')->controller(C::class)->group(function (): void {
    Route::get('summary', 'summary')->name('summary');
    Route::get('queues/{key}', 'queue')->name('queue');
    Route::get('cases', 'index')->name('index');
    Route::get('cases/{id}', 'show')->whereNumber('id')->name('show');
    Route::get('cases/{id}/events', 'events')->whereNumber('id')->name('events');
    Route::get('cases/{id}/reviewers', 'reviewers')->whereNumber('id')->name('reviewers');
    Route::post('cases/{id}/review', 'review')->whereNumber('id')->name('review');
    Route::put('cases/{id}/assignment', 'assign')->whereNumber('id')->name('assign');
});
