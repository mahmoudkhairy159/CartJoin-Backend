<?php

use Illuminate\Support\Facades\Route;
use Modules\VendorAdmin\Http\Controllers\VendorAdminController;

Route::middleware(['auth:sanctum'])->prefix('v1')->group(function () {
    Route::apiResource('vendoradmins', VendorAdminController::class)->names('vendoradmin');
});
