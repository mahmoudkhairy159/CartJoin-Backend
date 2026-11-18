<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\OrderReturn\App\Http\Controllers\Admin\OrderReturnController;

/*
|--------------------------------------------------------------------------
| Admin API Routes — OrderReturn Module
|--------------------------------------------------------------------------
|
| Platform Admin has read-only, cross-tenant visibility into returns. Every
| write path lives on the tenant surface.
|
*/

Route::prefix('v1')->name('admin-api.')->middleware(['auth:admin-api', 'permission:returns.show'])->group(function () {
    Route::get('returns', [OrderReturnController::class, 'index'])->name('returns.index');
    Route::get('returns/{return}', [OrderReturnController::class, 'show'])->whereNumber('return')->name('returns.show');
});
