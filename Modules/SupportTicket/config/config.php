<?php

declare(strict_types=1);

return [
    'name' => 'SupportTicket',
    'attachment_disk' => env('SUPPORT_TICKET_ATTACHMENT_DISK', 's3'),
    'topic_assignees' => json_decode((string) env('SUPPORT_TICKET_TOPIC_ASSIGNEES', '{}'), true) ?: [],
    'attachment_scan_endpoint' => env('SUPPORT_TICKET_ATTACHMENT_SCAN_ENDPOINT'),
    'sla_hours' => [
        1 => ['first_response' => 48, 'resolution' => 168],
        2 => ['first_response' => 24, 'resolution' => 72],
        3 => ['first_response' => 8, 'resolution' => 48],
        4 => ['first_response' => 2, 'resolution' => 24],
    ],
];
