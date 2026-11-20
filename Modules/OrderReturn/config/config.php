<?php

declare(strict_types=1);

return [
    'name' => 'OrderReturn',

    // Fallback for tenants without a configured return window.
    'return_window_days' => env('RETURN_WINDOW_DAYS', 14),
    'exchanges_enabled' => env('RETURN_EXCHANGES_ENABLED', false),
    'intake_expiration_days' => env('RETURN_INTAKE_EXPIRATION_DAYS', 30),
];
