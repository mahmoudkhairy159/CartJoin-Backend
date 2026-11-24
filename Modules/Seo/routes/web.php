<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Seo\App\Http\Controllers\User\SeoPublicController;

/*
    |--------------------------------------------------------------------------
    | Public SEO surface (REQ-072-003 / REQ-072-004)
    |--------------------------------------------------------------------------
    |
    | Guest-accessible, tenant-resolved (host subdomain → tenants.code, or
    | X-Tenant-Id header) endpoints: the sitemap index, sub-sitemaps, and
    | robots.txt. These routes are reserved and always serve discovery data.
    |
    | No auth middleware here by design — these are the public discovery
    | endpoints crawlers hit.
    |
*/

Route::get('/sitemap.xml', [SeoPublicController::class, 'sitemapIndex'])->name('seo.sitemap.index');
Route::get('/sitemap-{type}.xml', [SeoPublicController::class, 'sitemapType'])
    ->where('type', '(products|categories|pages|brands)(-[0-9]+)?')->name('seo.sitemap.type');
Route::get('/robots.txt', [SeoPublicController::class, 'robots'])->name('seo.robots');
