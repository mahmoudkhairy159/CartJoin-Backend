<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Seo\App\Http\Controllers\User\SeoRedirectResolveController;

Route::get('v1/seo/redirects/resolve', SeoRedirectResolveController::class)
    ->name('user-api.seo.redirects.resolve');
