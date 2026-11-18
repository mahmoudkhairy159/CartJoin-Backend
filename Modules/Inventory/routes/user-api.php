<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('user-api.')->group(function () {
    // Inventory is read internally by other services (e.g. Pricing); no public user endpoints.
});
