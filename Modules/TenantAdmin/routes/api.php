<?php

use Illuminate\Support\Facades\Route;
use Modules\TenantAdmin\Http\Controllers\TenantAdminController;

Route::middleware(['auth:sanctum'])->prefix('v1')->group(function () {
    Route::apiResource('tenantadmins', TenantAdminController::class)->names('tenantadmin');
});
