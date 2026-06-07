<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/


Route::get('/', function () {
    return "al-ouf BackEnd APIs";
});
// Simple login route for web authentication redirects
Route::get('/login', function () {
    return response()->json([
        'success' => false,
        'message' => 'Please use the API endpoints for authentication',
        'statusCode' => 401,
        'api_endpoints' => [
            'admin_login' => '/api/admin/login',
            'user_login' => '/api/user/login',
            'driver_login' => '/api/driver/login'
        ]
    ], 401);
})->name('login');
