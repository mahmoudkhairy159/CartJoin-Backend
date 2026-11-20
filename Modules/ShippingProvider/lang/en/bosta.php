<?php

declare(strict_types=1);

return [
    'not-ready' => 'This parcel needs a sealed packing plan and eligible payment before booking.',
    'cod-scope' => 'The Bosta pilot supports COD for one seller and one parcel per invoice.',
    'address' => 'Use a valid Egyptian delivery address.',
    'credentials' => 'Configure the Bosta API key and webhook secret for this store.',
    'booking-disabled' => 'Bosta booking is disabled for this store.',
    'tracking-present' => 'This parcel already has a tracking number or Bosta label.',
    'remittance-amounts' => 'Collected amount must be positive and equal to fees plus the net transfer.',
    'remittance-conflict' => 'This transfer and tracking number were already imported with different values.',
    'statement-conflict' => 'This statement or line reference was already imported with different values.',
    'statement-amount' => 'Collection and transfer amounts must be positive. Only adjustments may be negative.',
    'remittance-permission' => 'Reconcile Bosta COD remittances',
    'reverse-unavailable' => 'A Bosta pickup requires an approved return and a verified original Bosta delivery.',
    'reverse-recovery-conflict' => 'The pickup changed or is no longer eligible for recovery. Reload the return before trying again.',
    'reverse-recovery-unverified' => 'Bosta did not verify this return pickup. The pickup is still held for review.',
    'reverse-withdraw-blocked' => 'Only pickups that have never been submitted can be withdrawn here.',
    'collection-mismatch' => 'The verified Bosta collection does not match the payment amount. Review the delivery before confirming cash.',
    'withdraw-blocked' => 'This booking has entered carrier submission. Verify the carrier outcome before changing it.',
];
