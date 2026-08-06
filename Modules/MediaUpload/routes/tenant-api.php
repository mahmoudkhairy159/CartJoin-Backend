<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\MediaUpload\App\Http\Controllers\Tenant\MediaController;

Route::prefix('v1')->name('tenant-api.')->middleware('auth:tenant-api')->group(function (): void {
    Route::controller(MediaController::class)->prefix('media')->name('media.')->group(function (): void {
        Route::get('/', 'index')->name('index')->middleware('tenantPermission:media.show');
        Route::get('/quota', 'quota')->name('quota')->middleware('tenantPermission:media.show');
        Route::post('/presign', 'presign')->name('presign')->middleware('tenantPermission:media.upload');
        Route::post('/register', 'register')->name('register')->middleware('tenantPermission:media.upload');
        Route::delete('/{id}', 'destroy')->name('destroy')->whereNumber('id')->middleware('tenantPermission:media.delete');
    });
});
