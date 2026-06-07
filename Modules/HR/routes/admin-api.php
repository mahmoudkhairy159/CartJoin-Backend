<?php

use Illuminate\Support\Facades\Route;
use Modules\HR\App\Http\Controllers\Admin\LeaveRequestController;
use Modules\HR\App\Http\Controllers\Admin\PayslipController;
use Modules\HR\App\Http\Controllers\Admin\ResignationRequestController;

Route::prefix('v1')->name('admin-api.')->group(function () {

    // Payslips routes
    Route::controller(PayslipController::class)->name('payslips.')->prefix('/payslips')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/driver/{driverId}', 'indexByDriverId')->name('indexByDriverId');
        Route::post('/', 'store')->name('store');
        Route::put('/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');
        Route::get('/{id}', 'show')->name('show');
        Route::post('/export', 'exportPayslips')->name('export');
    });
    // Payslips routes

    // Resignation Requests routes
    Route::controller(ResignationRequestController::class)->name('resignation_requests.')->prefix('/resignation-requests')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/driver/{driverId}', 'indexByDriverId')->name('indexByDriverId');
        Route::post('/', 'store')->name('store');
        Route::get('/{id}', 'show')->name('show');
        Route::put('/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');
        Route::post('/{id}/approve', 'approve')->name('approve');
        Route::post('/{id}/reject', 'reject')->name('reject');
        Route::get('/status/{status}', 'getByStatus')->name('getByStatus');
        Route::get('/statistics', 'getStatistics')->name('getStatistics');
        Route::post('/export', 'exportResignationRequests')->name('export');
    });
    // Resignation Requests routes

    // Leave Requests routes
    Route::controller(LeaveRequestController::class)->name('leave_requests.')->prefix('/leave-requests')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/driver/{driverId}', 'indexByDriverId')->name('indexByDriverId');
        Route::post('/', 'store')->name('store');
        Route::get('/{id}', 'show')->name('show');
        Route::put('/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');
        Route::post('/{id}/approve', 'approve')->name('approve');
        Route::post('/{id}/reject', 'reject')->name('reject');
        Route::get('/status/{status}', 'getByStatus')->name('getByStatus');
        Route::get('/statistics', 'getStatistics')->name('getStatistics');
        Route::post('/export', 'exportLeaveRequests')->name('export');
    });
    // Leave Requests routes

});
