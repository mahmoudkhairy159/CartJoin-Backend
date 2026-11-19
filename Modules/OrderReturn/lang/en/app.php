<?php

declare(strict_types=1);

return [

    'returns' => [
        'list-retrieved' => 'Returns retrieved.',
        'retrieved' => 'Return retrieved.',
        'eligibility-retrieved' => 'Return eligibility retrieved.',
        'preview-generated' => 'Return preview generated.',
        'created' => 'Return request submitted.',
        'updated' => 'Return updated.',
        'approved' => 'Return approved.',
        'rejected' => 'Return rejected.',
        'received' => 'Return marked as received.',
        'restocked' => 'Qualifying items restocked.',
        'refunded' => 'Refund initiated for this return.',
        'exchanged' => 'Replacement order created.',
        'inspected' => 'Inspection recorded.',
        'shipment-attached' => 'Return shipment recorded.',
        'policy-retrieved' => 'Return policy retrieved.',
        'feature-unavailable' => 'The requested refund method is not available right now.',
    ],

    'return-status' => [
        'pending' => 'Pending',
        'approved' => 'Approved',
        'rejected' => 'Rejected',
        'received' => 'Received',
        'restocked' => 'Restocked',
        'refunded' => 'Refunded',
        'exchanged' => 'Exchanged',
    ],

    'return-item-condition' => [
        'new' => 'New',
        'good' => 'Good',
        'damaged' => 'Damaged',
        'unusable' => 'Unusable',
    ],

    'refund-method' => [
        'original-payment' => 'Original Payment',
        'store-credit' => 'Store Credit',
        'exchange' => 'Exchange',
    ],

    'vendor-recommendation' => [
        'approve' => 'Recommend Approval',
        'reject' => 'Recommend Rejection',
    ],

    'errors' => [
        'not-found' => 'Return not found.',
        'ineligible' => 'This order is not eligible for return.',
        'order-missing' => 'The order this return belongs to no longer exists.',
        'nothing-to-refund' => 'No inspected quantities are available to refund.',
        'refund-method-locked' => 'A refund using a different method is already recorded for this return.',
        'pickup-unresolved' => 'Resolve the carrier pickup before recording a manual shipment or receipt.',
        'exchange-unavailable' => 'A like-for-like replacement is unavailable. Check the return, original address and seller stock.',
        'restock-location-unavailable' => 'The original stock location cannot be resolved for this return. Review the inventory history before restocking.',
        'shipment-not-allowed' => 'Return shipping can only be recorded once the return is approved.',
    ],

    'acl' => [
        'returns' => [
            'returns' => 'Returns',
            'show' => 'View returns',
        ],
    ],

    'tenant-acl' => [
        'returns' => [
            'returns' => 'Returns',
            'show' => 'View returns',
            'update' => 'Update returns',
            'approve' => 'Approve returns',
            'reject' => 'Reject returns',
            'mark-received' => 'Mark Returns Received',
            'restock' => 'Restock Returns',
            'refund' => 'Refund Returns',
            'exchange' => 'Create replacement orders',
            'policy-manage' => 'Manage return policy',
        ],
    ],

    'vendor-acl' => [
        'returns' => [
            'returns' => 'Returns',
            'show' => 'View returns',
            'inspect' => 'Inspect Returns',
        ],
    ],

];
