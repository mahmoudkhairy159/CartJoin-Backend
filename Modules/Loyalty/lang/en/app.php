<?php

declare(strict_types=1);

return [
    'physical_hold_protected' => 'Points attached to a physically handed-off purchase remain held for financial review.',
    'split_requires_more_points' => 'These points cannot be split safely across the selected sellers. Remove points to continue, or check out each seller separately.',
    'validation-error-message' => 'Validation failed.',

    'program_not_active' => 'The loyalty program is not active.',
    'program_not_found' => 'Loyalty program not found.',
    'account_not_found' => 'Loyalty account not found.',
    'account_suspended' => 'This loyalty account is suspended.',
    'account_closed' => 'This loyalty account is closed.',
    'insufficient_points' => 'Insufficient loyalty points.',
    'below_minimum' => 'The requested points are below the redemption minimum.',
    'invalid_increment' => 'The requested points are not a valid redemption increment.',
    'exceeds_cap' => 'The redemption exceeds the allowed cart cap.',
    'wrong_currency' => 'The loyalty account currency does not match the cart.',
    'stale_policy' => 'The loyalty policy has changed; refresh the preview and try again.',
    'reservation_not_active' => 'The reservation is no longer active.',
    'reservation_expired' => 'The reservation has expired; restart checkout.',
    'duplicate_idempotency' => 'The idempotency key conflicts with a prior request.',
    'invalid_state_transition' => 'Invalid loyalty state transition.',
    'tier_overlap' => 'Tier thresholds must be strictly increasing without overlap.',
    'tier_not_deletable' => 'A referenced tier cannot be hard-deleted.',
    'adjustment_self_approval' => 'An adjustment above threshold cannot be self-approved.',
    'adjustment_below_floor' => 'The adjustment would breach the configured negative floor.',
    'adjustment_not_pending' => 'Only a pending adjustment can be approved or rejected.',
    'export_not_ready' => 'The export is not ready for download.',
    'export_expired' => 'The export has expired.',
    'feature_unavailable' => 'Loyalty is not available for this tenant.',
    'tenant_context_required' => 'A valid X-Tenant-Id storefront context is required.',

    'labels' => [
        'status' => [
            '1' => 'Active',
            '2' => 'Suspended',
            '3' => 'Closed',
        ],
        'program_status' => [
            '1' => 'Draft',
            '2' => 'Scheduled',
            '3' => 'Active',
            '4' => 'Paused',
            '5' => 'Winding down',
            '6' => 'Inactive',
        ],
        'transaction_type' => [
            '1' => 'Purchase earn',
            '2' => 'First order bonus',
            '3' => 'Referral bonus',
            '4' => 'Birthday bonus',
            '5' => 'Review bonus',
            '6' => 'Campaign bonus',
            '7' => 'Manual credit',
            '8' => 'Manual debit',
            '9' => 'Redemption debit',
            '10' => 'Redemption restore',
            '11' => 'Earn reversal',
            '12' => 'Expiry debit',
            '13' => 'Tier adjustment',
            '14' => 'Migration credit',
            '15' => 'Migration debit',
        ],
    ],

    'notifications' => [
        'expiry_title' => 'Your loyalty points expire soon',
        'expiry_message' => 'Some of your loyalty points expire within :days days.',
        'points_earned_subject' => 'You earned :points loyalty points',
        'points_expiring_subject' => 'Your loyalty points expire soon',
        'tier_changed_subject' => 'Your loyalty tier is now :tier',
        'points_redeemed_subject' => 'You redeemed :points loyalty points',
    ],

    'acl' => [
        'groups' => [
            'loyalty-program' => 'Loyalty program',
            'loyalty-accounts' => 'Loyalty accounts',
            'loyalty-tiers' => 'Loyalty tiers',
            'loyalty-adjustments' => 'Loyalty adjustments',
            'loyalty-reports' => 'Loyalty reports',
        ],
        'loyalty-program' => [
            'show' => 'View loyalty program',
            'manage' => 'Manage loyalty program',
            'activate' => 'Activate loyalty program versions',
        ],
        'loyalty-tiers' => [
            'show' => 'View loyalty tiers',
            'manage' => 'Manage loyalty tiers',
        ],
        'loyalty-accounts' => [
            'view' => 'View loyalty accounts',
            'manage_status' => 'Change loyalty account status',
            'adjust' => 'Submit loyalty adjustments',
            'approve_large_adjustment' => 'Approve large loyalty adjustments',
        ],
        'loyalty-reports' => [
            'view' => 'View loyalty reports',
            'liability-view' => 'View loyalty liability',
            'reconcile' => 'Reconcile loyalty',
            'export' => 'Export loyalty reports',
        ],
        'admin' => [
            'programs-show-all' => 'View all loyalty programs',
            'risk-monitor' => 'Monitor loyalty risk',
        ],
    ],
    'reconciliation' => [
        'queued' => 'Loyalty reconciliation queued.',
    ],
];
