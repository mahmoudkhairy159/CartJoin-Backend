<?php

declare(strict_types=1);

return [
    'name' => 'Review',
    'reminders_enabled' => env('REVIEW_REMINDERS_ENABLED', false),
    'inbox_invitations_enabled' => env('REVIEW_INBOX_INVITATIONS_ENABLED', false),
];
