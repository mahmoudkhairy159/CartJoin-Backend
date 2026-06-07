<?php

use Illuminate\Support\Facades\Route;
use Modules\User\App\Http\Controllers\Admin\UserController;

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

    // users routes
    Route::controller(UserController::class)->name('users.')->prefix('/users')->group(function () {
        // Export/Import routes
        Route::post('/export', 'exportUsers')->name('export');
        Route::post('/import', 'importUsers')->name('import');
        Route::post('/import/validate', 'validateImportUsers')->name('import.validate');
    });
    Route::controller(UserController::class)->name('users.')->prefix('/users')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');
        Route::get('/{id}/route-shifts', 'getUserRoutShifts')->name('getUserRoutShifts');
        Route::get('/tenant/{tenantId}', 'indexTenantUsers')->name('indexTenantUsers');
        Route::get('/{id}', 'show')->name('show');
        Route::get('/{id}/profile', 'showProfile')->name('showProfile');
        Route::get('/{id}/parents', 'getUserParents')->name('getUserParents');
        Route::get('/{id}/children', 'getUserChildren')->name('getUserChildren');
        Route::post('/{id}/toggle-status', 'toggleStatus')->name('toggle-status');
        Route::post('/', 'store')->name('store');
        Route::put('/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');

        Route::post('/{id}/restore-account', 'restoreUserAccount')->name('restore-account');

        // Parent-Child relationship routes
        Route::post('/assign-parent', 'assignParent')->name('assignParent');
        Route::post('/{childId}/create-and-assign-parent', 'createAndAssignParent')->name('createAndAssignParent');
        Route::post('/assign-child', 'assignChild')->name('assignChild');
        Route::post('/{parentId}/create-and-assign-child', 'createAndAssignChild')->name('createAndAssignChild');
        Route::delete('/{childId}/remove-parent/{parentId}', 'removeParent')->name('removeParent');
        Route::delete('/{parentId}/remove-child/{childId}', 'removeChild')->name('removeChild');
    });
    // users  routes

});
