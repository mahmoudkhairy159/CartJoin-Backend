<?php

use Illuminate\Support\Facades\Route;
use Modules\VendorAdmin\Http\Controllers\VendorAdminController;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::resource('vendoradmins', VendorAdminController::class)->names('vendoradmin');
});
