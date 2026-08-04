<?php

return [
    'name' => 'OrderReturn',

    /*
     * Days after delivery within which a return may be requested.
     *
     * Interim source (REQ-053-006): read only through
     * ReturnPolicyService::getReturnWindowDays(), which already takes a
     * tenant id, so a per-tenant Settings (032) value can replace this read
     * without touching a single caller.
     */
    'return_window_days' => env('RETURN_WINDOW_DAYS', 14),
];
