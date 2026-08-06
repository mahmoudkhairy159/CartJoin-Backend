<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\MediaUpload\App\Http\Controllers\Admin\MediaController;

Route::prefix('v1')->name('admin-api.')->middleware('auth:admin-api')->group(function (): void {
    Route::controller(MediaController::class)->prefix('media')->name('media.')->group(function (): void {
        Route::get('/{id}', 'show')->name('show')->whereNumber('id')->middleware('permission:media.show');
        Route::put('/quota-config', 'quotaConfig')->name('quota-config')->middleware('permission:media.quota-config');
        Route::post('/{id}/quarantine', 'quarantine')->name('quarantine')->whereNumber('id')->middleware('permission:media.abuse-takedown');
    });
});
