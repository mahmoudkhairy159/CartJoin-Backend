<?php

declare(strict_types=1);

return [
    'name' => 'TenantAdmin',
    'export_job_expiry_hours' => 24,
    'invite_accept_url' => env('TENANT_ADMIN_INVITE_ACCEPT_URL', '/auth/accept-invitation'),
    'invite_expiry_hours' => 48,
];
