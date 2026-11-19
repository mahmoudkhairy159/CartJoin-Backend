<?php

declare(strict_types=1);

return [
    'rule-type' => [
        'percentage' => 'Percentage',
        'fixed' => 'Fixed',
    ],
    'rule-status' => [
        'active' => 'Active',
        'inactive' => 'Inactive',
    ],
    'rule-scope' => [
        'tenant' => 'Store-wide',
        'vendor' => 'Vendor',
        'category' => 'Category',
        'product' => 'Product',
    ],
    'commission-status' => [
        'pending' => 'Pending',
        'available' => 'Available',
        'settled' => 'Settled',
        'reversed' => 'Reversed',
    ],
    'adjustment-type' => [
        'refund' => 'Refund',
        'return' => 'Return',
        'correction' => 'Correction',
        'goodwill' => 'Goodwill',
        'manual' => 'Manual',
    ],
    'resolution-source' => [
        'product-rule' => 'Product rule',
        'category-rule' => 'Category rule',
        'vendor-rule' => 'Vendor rule',
        'tenant-rule' => 'Store rule',
        'vendor-contract' => 'Vendor contract',
        'platform-default' => 'Platform default',
        'config-default' => 'Default setting',
    ],
    'tax-treatment' => [
        'exclusive' => 'Tax exclusive',
        'inclusive' => 'Tax inclusive',
        'inherit' => 'Inherit store tax mode',
    ],

    'acl' => [
        'groups' => [
            'commission-rules' => 'Commission Rules',
            'commissions' => 'Commissions',
            'commission-adjustments' => 'Commission Adjustments',
        ],
        'commission' => [
            'manage' => 'Manage commission rules',
            'show' => 'View commissions',
            'adjust' => 'Record manual commission adjustments',
            'report' => 'View commission reports',
        ],
    ],

    'rules' => [
        'list-retrieved' => 'Commission rules retrieved.',
        'retrieved' => 'Commission rule retrieved.',
        'created' => 'Commission rule created.',
        'bulk-created' => 'Commission rules created.',
        'updated' => 'Commission rule updated.',
        'deleted' => 'Commission rule deleted.',
        'activated' => 'Commission rule activated.',
        'deactivated' => 'Commission rule deactivated.',
        'not-found' => 'Commission rule not found.',
    ],
    'commissions' => [
        'list-retrieved' => 'Commissions retrieved.',
        'retrieved' => 'Commission retrieved.',
        'preview' => 'Commission preview (non-binding).',
        'preview-non-binding' => 'The final commission uses the saved order-item details when payment is collected.',
        'not-found' => 'Commission not found.',
        'capture-started' => 'Commission recording has started.',
        'capture-ineligible' => 'Commission capture requires a confirmed original order.',
        'export-queued' => 'Vendor statement export queued.',
    ],
    'adjustments' => [
        'list-retrieved' => 'Commission adjustments retrieved.',
        'created' => 'Commission adjustment created.',
        'already-recorded' => 'This commission adjustment was already recorded.',
        'request-conflict' => 'This request key is already associated with different adjustment details.',
        'not-found' => 'Commission adjustment not found.',
    ],

    'errors' => [
        'configuration-missing' => 'No commission configuration resolves a rate for this vendor.',
        'ambiguous-rule' => 'Two or more active rules tie on priority and specificity.',
        'invalid-tenant-relationship' => 'The referenced :model does not belong to the current store.',
        'rule-in-use' => 'Commission rule is referenced by historical commission records and cannot be deleted.',
        'rule-window-overlap' => 'The date window overlaps rule #:id at the same scope, currency and priority.',
        'rule-invalid-window' => 'The end time must be after the start time.',
        'rule-invalid-datetime' => 'Enter a valid date and time with a UTC offset.',
        'rule-backdated' => 'Choose a current or future time for new rule terms.',
        'rule-replacement-requires-future' => 'A replacement rule must have a future start time.',
        'rule-invalid-replacement' => 'The previous rule must be active, match the scope, currency and priority, and still be in effect at the replacement boundary.',
        'rule-linked-window' => 'The start, scope and activation of a linked replacement are locked to preserve the scheduled change.',
        'rule-history-locked' => 'These terms are already effective. Schedule a replacement to change future rates.',
        'rule-invalid-amount' => 'Enter a nonnegative amount with no more than two decimal places.',
        'rule-invalid-currency' => 'Choose an existing currency.',
        'rule-currency-required' => 'Choose the currency that denominates this fee.',
        'rule-extra-flat-percentage-only' => 'Only percentage rules can have a separate flat amount.',
        'duplicate-commission' => 'A commission record already exists for this order item.',
        'reversal-exceeds-commission' => 'Cumulative reversal would exceed the original commission amount.',
        'settled-immutable' => 'A settled commission row is immutable; record a compensating adjustment instead.',
        'unsupported-currency-precision' => 'Currency precision other than 2 decimal places is not supported.',
        'validation-error-message' => 'The given data was invalid.',
    ],
];
