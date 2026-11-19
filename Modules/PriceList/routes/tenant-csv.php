<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\PriceList\App\Http\Controllers\Tenant\PriceListCsvController;

Route::prefix('price-lists/{id}/draft')->name('price-lists.draft.')->where(['id' => '[0-9]+'])
    ->middleware('auth:tenant-api')->controller(PriceListCsvController::class)->group(function (): void {
        Route::middleware('tenantPermission:price_lists.manage_items')->group(function (): void {
            Route::post('imports', 'startImport')->name('imports.store');
            Route::get('imports/{import}', 'showImport')->whereUuid('import')->name('imports.show');
            Route::post('imports/{import}/apply', 'applyImport')->whereUuid('import')->name('imports.apply');
        });

        Route::middleware('tenantPermission:price_lists.show')->group(function (): void {
            Route::post('exports', 'startExport')->name('exports.store');
            Route::get('exports/{export}', 'showExport')->whereUuid('export')->name('exports.show');
            Route::get('exports/{export}/download', 'download')->whereUuid('export')->name('exports.download');
        });
    });
