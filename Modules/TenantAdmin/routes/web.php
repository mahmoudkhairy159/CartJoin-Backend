<?php

use Illuminate\Support\Facades\Route;
use Modules\TenantAdmin\Http\Controllers\TenantAdminController;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::resource('tenantadmins', TenantAdminController::class)->names('tenantadmin');
});
