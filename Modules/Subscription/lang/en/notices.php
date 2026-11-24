<?php

declare(strict_types=1);

return [
    'forbidden' => 'You do not have permission to manage this billing notice.',
    'verification_unavailable' => 'Add a valid email address to your account and make sure billing email is available.',
    'invalid_code' => 'Enter a valid, unexpired verification code.',
    'verification_title' => 'Verify your CartJoin billing email',
    'verification_body' => 'Enter :code in the CartJoin dashboard. This code expires in 10 minutes.',
    'no_retryable_delivery' => 'No pending or failed delivery is eligible to retry yet.',
    'open_billing' => 'Open Subscription & setup in your CartJoin store dashboard to review this update.',
    'review_billing' => 'Review billing in CartJoin',
    'deadline' => 'The deadline is :date.',
    'resources' => [
        'orders' => 'order',
        'products' => 'product',
        'staff' => 'staff',
        'vendors' => 'vendor',
        'branches' => 'branch',
    ],
    'events' => [
        'activation_required' => 'Choose and confirm a paid package to start selling.',
        'trial_expired' => 'Your trial ended. Activate a paid package to reopen new sales. Existing purchase servicing is available.',
        'grace_ending_1' => 'Your renewal grace period is ending. Review your billing to avoid a pause in new sales.',
        'plan_applied' => 'Your new package is active. Review your access and capacity in Subscription.',
        'access_restored' => 'Your subscription access has been restored. Your store can accept new purchases again.',
        'scheduled_change_cancelled' => 'Your scheduled package change was cancelled.',
        'renewal_invoice_blocked' => 'Resolve an existing subscription invoice to continue renewal.',
        'invoice_voided' => 'One of your subscription invoices was voided. Review billing for the next step.',
        'renewal_ending_7' => 'Your subscription renews in the next seven days.',
        'renewal_ending_1' => 'Your subscription renews within one day.',
        'live_payment_paid' => 'Paymob confirmed your subscription payment.',
        'live_payment_declined' => 'Paymob declined your subscription payment. Review the invoice in Billing.',
        'quota_80' => 'Your store reached 80% of its :resource capacity for this package.',
        'quota_100' => 'Your store reached its :resource limit. Review usage before adding more.',
    ],
];
