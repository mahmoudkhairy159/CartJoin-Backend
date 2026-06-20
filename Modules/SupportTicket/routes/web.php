<?php

use Illuminate\Support\Facades\Route;
use Modules\SupportTicket\Http\Controllers\SupportTicketController;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::resource('supporttickets', SupportTicketController::class)->names('supportticket');
});
