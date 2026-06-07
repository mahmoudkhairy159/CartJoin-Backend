<?php

use Illuminate\Support\Facades\Route;
use Modules\HR\App\Http\Controllers\Driver\LeaveRequestController;
use Modules\HR\App\Http\Controllers\Driver\PayslipController;
use Modules\HR\App\Http\Controllers\Driver\ResignationRequestController;

Route::prefix('v1')->name('driver-api.')->group(function () {
    // Payslips routes
    Route::controller(PayslipController::class)->name('payslips.')->prefix('/payslips')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{id}', 'show')->name('show');
    });
    // Payslips routes

    // Resignation Requests routes
    Route::controller(ResignationRequestController::class)->name('resignation_requests.')->prefix('/resignation-requests')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/{id}', 'show')->name('show');
    });
    // Resignation Requests routes

    // Leave Requests routes
    Route::controller(LeaveRequestController::class)->name('leave_requests.')->prefix('/leave-requests')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/{id}', 'show')->name('show');
        Route::put('/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');
    });
    // Leave Requests routes
});
