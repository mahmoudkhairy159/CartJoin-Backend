<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| User API Routes
|--------------------------------------------------------------------------
|
| TenantAdmin module exposes no user (api/user) surface today. Tenant-admin
| and admin surfaces live in admin-api.php / tenant-api.php.
|
*/

Route::middleware('api')->group(function () {
    // Intentionally empty.
});
