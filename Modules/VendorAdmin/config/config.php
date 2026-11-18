<?php

declare(strict_types=1);

return [
    'name' => 'VendorAdmin',

    // GAP-001: frontend route the invite email's action button links to
    // (?token=... is appended). The vendor-portal SPA owns this page.
    'invite_accept_url' => env('VENDOR_ADMIN_INVITE_ACCEPT_URL', '/vendor/invites/accept'),
];
