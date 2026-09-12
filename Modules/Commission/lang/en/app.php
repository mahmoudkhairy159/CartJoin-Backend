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
        'tenant' => 'Tenant-wide',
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
        'tenant-rule' => 'Tenant rule',
        'vendor-contract' => 'Vendor contract',
        'platform-default' => 'Platform default',
        'config-default' => 'Config default',
    ],
    'tax-treatment' => [
        'exclusive' => 'Tax exclusive',
        'inclusive' => 'Tax inclusive',
        'inherit' => 'Inherit tenant tax mode',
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
        'preview-non-binding' => 'Actual commission is calculated from frozen order-item snapshots at capture.',
        'not-found' => 'Commission not found.',
        'capture-started' => 'Commission capture dispatched.',
        'export-queued' => 'Vendor statement export queued.',
    ],
    'adjustments' => [
        'list-retrieved' => 'Commission adjustments retrieved.',
        'created' => 'Commission adjustment created.',
        'already-recorded' => 'This commission adjustment was already recorded.',
        'not-found' => 'Commission adjustment not found.',
    ],

    'errors' => [
        'configuration-missing' => 'No commission configuration resolves a rate for this vendor.',
        'ambiguous-rule' => 'Two or more active rules tie on priority and specificity.',
        'invalid-tenant-relationship' => 'The referenced :model does not belong to the current tenant.',
        'rule-in-use' => 'Commission rule is referenced by historical commission records and cannot be deleted.',
        'duplicate-commission' => 'A commission record already exists for this order item.',
        'reversal-exceeds-commission' => 'Cumulative reversal would exceed the original commission amount.',
        'settled-immutable' => 'A settled commission row is immutable; record a compensating adjustment instead.',
        'unsupported-currency-precision' => 'Currency precision other than 2 decimal places is not supported.',
        'validation-error-message' => 'The given data was invalid.',
    ],
];
