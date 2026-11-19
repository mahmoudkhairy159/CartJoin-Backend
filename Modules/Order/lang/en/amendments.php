<?php

declare(strict_types=1);

return [
    'permission' => 'Amend orders before handoff',
    'not-editable' => 'This order cannot be amended while fulfillment or settlement is in progress.',
    'reason-required' => 'Enter a reason for the amendment.',
    'command-conflict' => 'This amendment ID already belongs to another request.',
    'revision-conflict' => 'Reload the order amendments before trying again.',
    'payment-not-settled' => 'Settle the order payment before reducing quantities.',
    'cancel-instead' => 'Cancel the order to remove all remaining units.',
    'quantity-unavailable' => 'The requested quantity is unavailable for reduction.',
    'reduction-recorded' => 'Quantity reduction recorded.',
    'reduction-abandoned' => 'Quantity reduction abandoned.',
    'reduction-financial-attention' => 'Finance must reconcile the refund before this quantity reduction can be abandoned.',
    'address-quote-unavailable' => 'The original shipping quote could not be verified. Ask the store to review the delivery address.',
    'address-unchanged' => 'Enter a delivery address change.',
    'address-unverified' => 'The original and corrected delivery locations must resolve to verified countries, regions and cities.',
    'address-service-changed' => 'The correction requires the original shipping zone, service and charge. Ask the store to review this change.',
    'address-phone-invalid' => 'Enter a valid delivery phone number.',
    'address-recorded' => 'Delivery address correction recorded.',
];
