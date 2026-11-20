<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Cms\App\Http\Controllers\CmsEditorPreviewController;
use Modules\Cms\App\Http\Controllers\Tenant\CmsPageController;
use Modules\Cms\App\Http\Controllers\Tenant\ContentBlockController;
use Modules\Cms\App\Http\Controllers\Tenant\NavigationMenuController;

/*
    |--------------------------------------------------------------------------
    | Tenant API Routes — Cms Module
    |--------------------------------------------------------------------------
    |
    | Full CRUD over the tenant's own pages, content blocks and navigation
    | menus, plus the page lifecycle transitions (REQ-043-001..003).
    | Auth and permission middleware are declared in the controllers.
    |
*/

Route::prefix('v1')->name('tenant-api.')->group(function () {

    Route::prefix('cms')->group(function () {
        Route::get('/editor-preview', [CmsEditorPreviewController::class, 'tenant'])
            ->middleware('auth:tenant-api')->name('cms.editor-preview');

        // CMS pages
        Route::controller(CmsPageController::class)->prefix('pages')->name('cms-pages.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::get('/{id}', 'show')->name('show');
            Route::put('/{id}', 'update')->name('update');
            Route::delete('/{id}', 'destroy')->name('destroy');

            // Lifecycle transitions
            Route::post('/{id}/publish', 'publish')->name('publish');
            Route::post('/{id}/archive', 'archive')->name('archive');
            Route::patch('/{id}/status', 'transition')->name('status');
            Route::get('/{id}/preview', 'preview')->name('preview');
            Route::post('/{id}/preview-link', 'previewLink')->name('preview-link');
            Route::get('/{id}/revisions', 'revisions')->name('revisions.index');
            Route::post('/{id}/revisions/{revision}/restore', 'restoreRevision')->whereNumber('revision')->name('revisions.restore');
            Route::post('/{id}/schedule', 'schedule')->name('schedule.store');
            Route::delete('/{id}/schedule', 'cancelSchedule')->name('schedule.destroy');
            Route::get('/{id}/media', 'media')->name('media.index');
            Route::post('/{id}/media', 'attachMedia')->name('media.store');
            Route::patch('/{id}/media/{mediaId}', 'updateMedia')->whereNumber('mediaId')->name('media.update');
            Route::delete('/{id}/media/{mediaId}', 'detachMedia')->whereNumber('mediaId')->name('media.destroy');
        });

        // Content blocks
        Route::controller(ContentBlockController::class)->prefix('content-blocks')->name('content-blocks.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::get('/preview-list', 'previewList')->name('preview-list');
            Route::get('/{id}', 'show')->name('show');
            Route::put('/{id}', 'update')->name('update');
            Route::delete('/{id}', 'destroy')->name('destroy');
            Route::patch('/{id}/toggle-is-active', 'toggleIsActive')->name('toggleIsActive');
            Route::post('/{id}/publish', 'publish')->name('publish');
            Route::get('/{id}/revisions', 'revisions')->name('revisions');
            Route::post('/{id}/revisions/{revisionId}/restore', 'restore')->whereNumber('revisionId')->name('restore');
        });

        Route::controller(ContentBlockController::class)->prefix('content-block-placements')->name('content-block-placements.')->group(function () {
            Route::get('/journal', 'journal')->name('journal');
            Route::put('/journal', 'updateJournal')->name('update-journal');
        });

        // Navigation menus
        Route::controller(NavigationMenuController::class)->prefix('navigation-menus')->name('navigation-menus.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::get('/{id}', 'show')->name('show');
            Route::put('/{id}', 'update')->name('update');
            Route::delete('/{id}', 'destroy')->name('destroy');
            Route::patch('/{id}/toggle-is-active', 'toggleIsActive')->name('toggleIsActive');
            Route::post('/{id}/publish', 'publish')->name('publish');
            Route::get('/{id}/revisions', 'revisions')->name('revisions');
            Route::post('/{id}/revisions/{revisionId}/restore', 'restore')->whereNumber('revisionId')->name('restore');
        });

    });

});
