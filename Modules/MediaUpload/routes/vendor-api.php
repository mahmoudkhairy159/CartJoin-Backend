<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\MediaUpload\App\Http\Controllers\Vendor\MediaController;

Route::prefix('v1')->name('vendor-api.')->middleware('auth:vendor-api')->group(function (): void {
    Route::controller(MediaController::class)->prefix('media')->name('media.')->group(function (): void {
        Route::get('/', 'index')->name('index')->middleware('vendorPermission:media.show');
        Route::post('/presign', 'presign')->name('presign')->middleware('vendorPermission:media.upload');
        Route::post('/register', 'register')->name('register')->middleware('vendorPermission:media.upload');
        Route::delete('/{id}', 'destroy')->name('destroy')->whereNumber('id')->middleware('vendorPermission:media.delete');
    });
});
