<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Cms\App\Http\Controllers\User\CmsController;

/*
    |--------------------------------------------------------------------------
    | User (Storefront) API Routes — Cms Module
    |--------------------------------------------------------------------------
    |
    | Guest-accessible by design (REQ-043-004) — the scaffold's original
    | `auth:user-api` gate was wrong for policy/informational pages, whose
    | primary audience is pre-signup visitors. No auth middleware is applied
    | here and none in the controller; the tenant is resolved from the
    | authenticated claim when a token is present, otherwise from the request
    | host or a validated X-Tenant-Id header.
    |
    | Only published pages and active blocks/menus are exposed.
    |
*/

Route::prefix('v1')->name('user-api.')->group(function () {

    Route::controller(CmsController::class)->prefix('cms')->name('cms.')->group(function () {

        Route::get('/pages', 'pages')->name('pages.index');
        Route::get('/pages/{slug}', 'page')
            ->where('slug', '[^/]+')
            ->name('pages.show');
        Route::get('/pages/{slug}/redirect', 'pageRedirect')->where('slug', '[^/]+')->name('pages.redirect');
        Route::get('/preview/{token}', 'pagePreview')->where('token', '[A-Za-z0-9_-]+')->middleware('throttle:30,1')->name('pages.preview');

        Route::get('/content-blocks', 'contentBlocks')->name('content-blocks.index');
        Route::get('/content-blocks/{key}', 'contentBlock')
            ->where('key', '[a-z0-9_-]+')
            ->name('content-blocks.show');

        Route::get('/navigation-menus', 'navigationMenus')->name('navigation-menus.index');
        Route::get('/navigation-menus/{location}', 'navigationMenu')
            ->where('location', '[a-z0-9_-]+')
            ->name('navigation-menus.show');

    });

});
