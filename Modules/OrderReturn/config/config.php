<?php

return [
    'name' => 'OrderReturn',

    // Fallback for tenants without a configured return window.
    'return_window_days' => env('RETURN_WINDOW_DAYS', 14),
];
