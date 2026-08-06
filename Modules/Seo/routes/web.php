<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Seo\App\Http\Controllers\User\SeoPublicController;
use Modules\Seo\App\Http\Middleware\HandleSeoRedirectsMiddleware;

/*
    |--------------------------------------------------------------------------
    | Public SEO surface (REQ-072-003 / REQ-072-004)
    |--------------------------------------------------------------------------
    |
    | Guest-accessible, tenant-resolved (host subdomain → tenants.code, or
    | X-Tenant-Id header) endpoints: the sitemap index, sub-sitemaps, and
    | robots.txt. The redirect middleware runs on this group so any path that
    | matches a tenant redirect short-circuits to its destination before the
    | sitemap/robots handlers run.
    |
    | No auth middleware here by design — these are the public discovery
    | endpoints crawlers hit.
    |
*/

Route::middleware([HandleSeoRedirectsMiddleware::class])->group(function (): void {
    Route::get('/sitemap.xml', [SeoPublicController::class, 'sitemapIndex'])->name('seo.sitemap.index');
    Route::get('/sitemap-{type}.xml', [SeoPublicController::class, 'sitemapType'])->where('type', 'products|categories|pages|brands')->name('seo.sitemap.type');
    Route::get('/robots.txt', [SeoPublicController::class, 'robots'])->name('seo.robots');
});
