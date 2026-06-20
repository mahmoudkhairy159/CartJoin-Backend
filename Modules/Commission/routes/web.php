<?php

use Illuminate\Support\Facades\Route;
use Modules\Commission\Http\Controllers\CommissionController;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::resource('commissions', CommissionController::class)->names('commission');
});
