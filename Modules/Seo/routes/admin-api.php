<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Seo\App\Http\Controllers\Admin\SeoController;

/*
    |--------------------------------------------------------------------------
    | Admin API — platform-admin read-only cross-tenant oversight
    |--------------------------------------------------------------------------
    | Auth + permission middleware are applied in the controller constructor.
    | Mutations are the tenant's responsibility; the admin surface only reads.
    |
*/

Route::prefix('v1')->name('admin-api.')->group(function (): void {
    Route::get('seo/redirects', [SeoController::class, 'redirectIndex'])->name('seo.redirects.index');
    Route::get('seo/redirects/{redirect}', [SeoController::class, 'redirectShow'])->name('seo.redirects.show');
    Route::get('seo/meta', [SeoController::class, 'metaIndex'])->name('seo.meta.index');
});
