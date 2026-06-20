<?php

use Illuminate\Support\Facades\Route;
use Modules\ImportExport\Http\Controllers\ImportExportController;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::resource('importexports', ImportExportController::class)->names('importexport');
});
