<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Seo\App\Http\Controllers\Tenant\SeoMetaController;
use Modules\Seo\App\Http\Controllers\Tenant\SeoRedirectController;
use Modules\Seo\App\Http\Controllers\Tenant\SeoRedirectToolsController;
use Modules\Seo\App\Http\Controllers\Tenant\SeoSettingsController;
use Modules\Seo\App\Http\Controllers\Tenant\SitemapController;

/*
    |--------------------------------------------------------------------------
    | Tenant API — full SEO management surface
    |--------------------------------------------------------------------------
    | Auth + permission middleware are applied in each controller's
    | constructor. `tenant_id` is always resolved from the auth claim,
    | never the body.
    |
*/

Route::prefix('v1')->name('tenant-api.')->middleware('auth:tenant-api')->group(function (): void {
    // Redirects (chain collapse + loop prevention run on every write)
    Route::get('seo/redirects', [SeoRedirectController::class, 'index'])->name('seo.redirects.index');
    Route::post('seo/redirects', [SeoRedirectController::class, 'store'])->name('seo.redirects.store');
    Route::put('seo/redirects/{redirect}', [SeoRedirectController::class, 'update'])->name('seo.redirects.update');
    Route::delete('seo/redirects/{redirect}', [SeoRedirectController::class, 'destroy'])->name('seo.redirects.destroy');
    Route::post('seo/redirects/test', [SeoRedirectToolsController::class, 'test'])->name('seo.redirects.test');
    Route::get('seo/redirects/export', [SeoRedirectToolsController::class, 'export'])->name('seo.redirects.export');
    Route::post('seo/redirects/import', [SeoRedirectToolsController::class, 'import'])->name('seo.redirects.import');
    Route::post('seo/redirects/bulk', [SeoRedirectToolsController::class, 'bulk'])->name('seo.redirects.bulk');
    Route::get('seo/redirects/diagnostics', [SeoRedirectToolsController::class, 'diagnostics'])->name('seo.redirects.diagnostics');

    // Meta overrides (override-or-default block)
    Route::get('seo/meta/entities/{entityType}', [SeoMetaController::class, 'entities'])->name('seo.meta.entities');
    Route::get('seo/meta/{entityType}/{entityId}', [SeoMetaController::class, 'show'])->whereNumber('entityId')->name('seo.meta.show');
    Route::put('seo/meta/{entityType}/{entityId}', [SeoMetaController::class, 'update'])->whereNumber('entityId')->name('seo.meta.update');

    // The 6 tenant_settings SEO fields
    Route::get('seo/settings', [SeoSettingsController::class, 'show'])->name('seo.settings.show');
    Route::put('seo/settings', [SeoSettingsController::class, 'update'])->name('seo.settings.update');
    Route::post('seo/settings/robots/validate', [SeoSettingsController::class, 'validateRobots'])->name('seo.settings.robots.validate');

    // Manual sitemap regeneration (same logic as the nightly job)
    Route::post('seo/sitemap/regenerate', [SitemapController::class, 'regenerate'])->name('seo.sitemap.regenerate');
    Route::get('seo/sitemap/status', [SitemapController::class, 'status'])->name('seo.sitemap.status');
});
