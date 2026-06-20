<?php

use Illuminate\Support\Facades\Route;
use Modules\CommerceReport\Http\Controllers\CommerceReportController;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::resource('commercereports', CommerceReportController::class)->names('commercereport');
});
