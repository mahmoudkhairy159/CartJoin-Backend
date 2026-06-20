<?php

use Illuminate\Support\Facades\Route;
use Modules\ContactMessage\Http\Controllers\ContactMessageController;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::resource('contactmessages', ContactMessageController::class)->names('contactmessage');
});
