<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Settings\App\Http\Controllers\FeatureAccessController;

Route::get('v1/feature-access', [FeatureAccessController::class, 'customer'])
    ->middleware('auth:user-api')->name('user-api.feature-access.show');
