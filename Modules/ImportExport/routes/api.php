<?php

use Illuminate\Support\Facades\Route;
use Modules\ImportExport\Http\Controllers\ImportExportController;

Route::middleware(['auth:sanctum'])->prefix('v1')->group(function () {
    Route::apiResource('importexports', ImportExportController::class)->names('importexport');
});
