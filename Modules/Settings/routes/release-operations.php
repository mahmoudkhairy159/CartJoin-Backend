<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Settings\App\Http\Controllers\Admin\FeatureReleaseOperationsController;

Route::prefix('v1/settings/feature-releases/{key}')->name('admin-api.feature-releases.')
    ->middleware('auth:admin-api')->controller(FeatureReleaseOperationsController::class)->group(function (): void {
        Route::get('health', 'health')->name('health');
        Route::post('notices', 'publish')->middleware('permission:settings.feature-releases.communicate')->name('notices.publish');
    });
