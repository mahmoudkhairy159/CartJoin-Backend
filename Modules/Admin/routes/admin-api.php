<?php

use Illuminate\Support\Facades\Route;
use Modules\Admin\App\Http\Controllers\AdminsController;
use Modules\Admin\App\Http\Controllers\AuthController;
use Modules\Admin\App\Http\Controllers\ForgotPasswordController;
use Modules\Admin\App\Http\Controllers\PermissionsController;
use Modules\Admin\App\Http\Controllers\ResetPasswordController;
use Modules\Admin\App\Http\Controllers\RolesController;

/*
    |--------------------------------------------------------------------------
    | API Routes
    |--------------------------------------------------------------------------
    |
    | Here is where you can register API routes for your application. These
    | routes are loaded by the RouteServiceProvider within a group which
    | is assigned the "api" middleware group. Enjoy building your API!
    |
*/

Route::prefix('v1')->name('admin-api.')->group(function () {
    // Auth routes
    Route::controller(AuthController::class)->name('auth.')->prefix('/auth')->group(function () {
        Route::post('/login', 'create')->name('login');
        Route::post('/logout', 'destroy')->name('logout');
        Route::post('/refresh-token', 'refresh')->name('refresh-token');
        Route::post('/update-info', 'update')->name('update-info');
        Route::get('/get-info', 'get')->name('get-info');
    });
    // Auth routes
    // forgot Password

    Route::controller(ForgotPasswordController::class)->group(function () {
        Route::post('/forgot-password', 'forgot')->name('forgot-password');
        Route::post('/resend-otp-code', 'resendCode')->name('forgot-password.resend-otp-code');
    });
    // forgot Password

    // Reset Password

    Route::controller(ResetPasswordController::class)->group(function () {
        Route::post('/reset-password', 'reset')->name('reset');
        Route::post('/verify-otp-code', 'verify')->name('verify');
    });
    // Reset Password

    // Permissions routes
    Route::controller(PermissionsController::class)->name('permissions.')->prefix('/permissions')->group(function () {
        Route::get('/', 'index')->name('index');
    });
    // Permissions routes

    // Roles routes
    Route::controller(RolesController::class)->name('roles.')->prefix('/roles')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');
        Route::get('/list', 'getAllWithoutPagination')->name('getAllWithoutPagination');
        Route::get('/{id}', 'show')->name('show');
        Route::post('/', 'store')->name('store');
        Route::put('/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');
    });
    // Roles routes

    // Admins routes
    Route::controller(AdminsController::class)->name('admins.')->prefix('/admins')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');
        Route::get('/{id}', 'show')->name('show');
        Route::post('/', 'store')->name('store');
        Route::put('/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');
        Route::post('/{id}/deactivate', 'deactivateAdmin')->name('deactivate');
        Route::post('/export', 'exportAdmins')->name('export');
        Route::post('/import', 'importAdmins')->name('import');
        Route::post('/import/validate', 'validateImportAdmins')->name('import.validate');
    });
    // Admins routes

    // FCM token routes
    Route::controller(AuthController::class)->name('auth.')->prefix('/me')->group(function () {
        Route::post('/update-fcm-token', 'setFcmToken')->name('setFcmToken');
        Route::get('/get-fcm-token', 'getFcmToken')->name('getFcmToken');
    });
    // FCM token routes

});
