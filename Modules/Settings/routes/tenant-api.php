<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Settings\App\Http\Controllers\Tenant\SettingController;

/*
|--------------------------------------------------------------------------
| Settings — Tenant API (tenant-api guard)
|--------------------------------------------------------------------------
|
| No {id} segment by design: the acting tenant is resolved from the JWT, so
| there is no addressable "other tenant" on this surface (REQ-032-002).
*/

Route::prefix('v1')->name('tenant-api.')->group(function () {

    Route::controller(SettingController::class)
        ->name('settings.')
        ->prefix('/settings')
        ->group(function () {
            Route::get('/', 'show')->name('show');
            Route::get('/currencies', 'currencyOptions')->name('currencies');
            Route::put('/', 'update')->name('update');
            // Export only — import is Admin-only, since it would otherwise
            // bypass the `tenant_writable` whitelist (REQ-032-009).
            Route::get('/export', 'export')->name('export');
        });

});
