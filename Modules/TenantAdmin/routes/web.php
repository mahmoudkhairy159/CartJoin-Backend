<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| TenantAdmin module exposes no web routes today. API surfaces are registered
| via admin-api.php and tenant-api.php (see App\Providers\RouteServiceProvider).
|
*/

Route::group(['middleware' => 'web'], function () {
    // Intentionally empty.
});
