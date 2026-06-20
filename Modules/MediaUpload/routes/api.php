<?php

use Illuminate\Support\Facades\Route;
use Modules\MediaUpload\Http\Controllers\MediaUploadController;

Route::middleware(['auth:sanctum'])->prefix('v1')->group(function () {
    Route::apiResource('mediauploads', MediaUploadController::class)->names('mediaupload');
});
