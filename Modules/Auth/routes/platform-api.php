<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Auth\App\Http\Controllers\Platform\CustomerSessionController;

Route::post('login', [CustomerSessionController::class, 'login'])->middleware('throttle:10,1')->name('login');
Route::middleware('auth:user-api')->group(function (): void {
    Route::get('session', [CustomerSessionController::class, 'show'])->name('session');
    Route::delete('session', [CustomerSessionController::class, 'destroy'])->name('logout');
});
