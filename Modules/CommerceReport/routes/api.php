<?php

use Illuminate\Support\Facades\Route;
use Modules\CommerceReport\Http\Controllers\CommerceReportController;

Route::middleware(['auth:sanctum'])->prefix('v1')->group(function () {
    Route::apiResource('commercereports', CommerceReportController::class)->names('commercereport');
});
