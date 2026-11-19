<?php

declare(strict_types=1);

return [
    'approve_proposals' => 'Approve flash-sale proposals',
    'propose' => 'Propose and withdraw flash-sale offers',
    'invalid_markdown' => 'The sale price must be lower than the regular price and within the maximum markdown.',
    'stale_revision' => 'The proposal has changed. Reload it to review the current terms.',
    'reminder_closed' => 'Reminders are available before this campaign starts.',
    'status' => ['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected', 'withdrawn' => 'Withdrawn', 'superseded' => 'Superseded'],
    'notices' => [
        'live' => ['title' => 'Your flash sale is live', 'message' => ':campaign has started.'],
        'started' => ['title' => 'Flash sale started', 'message' => ':campaign is now live.'],
        'ended' => ['title' => 'Flash sale ended', 'message' => ':campaign is no longer accepting offers.'],
        'exhausted' => ['title' => 'Flash-sale allocation claimed', 'message' => 'All allocated units in :campaign are currently claimed.'],
    ],
];
