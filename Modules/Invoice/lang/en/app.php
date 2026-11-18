<?php

declare(strict_types=1);

return [

    'notifications' => [
        'invoice-available' => [
            'subject' => 'Your invoice :number is available',
            'line' => 'Your invoice is available. **`:number`**',
        ],
    ],

    'invoices' => [
        'list-retrieved' => 'Invoices retrieved.',
        'retrieved' => 'Invoice retrieved.',
        'cancelled' => 'Invoice cancelled.',
        'not-ready' => 'The invoice PDF is not ready yet.',
        'export-queued' => 'Invoice export has been queued.',
    ],

    // Checkout owns the buyer's POST /api/user/v1/checkout surface: one
    // checkout issues one umbrella invoice over N vendor-split orders.
    'checkout' => [
        'shipping-reselect' => 'Select an available shipping method for this address.',
        'shipping-unavailable' => 'Shipping quotes are temporarily unavailable. Please retry.',
        'success' => 'Order placed successfully.',
        'payment-unavailable' => 'Your order was created, but payment could not be started because no payment method is available right now. Please contact support.',
        'idempotency-key-required' => 'Idempotency-Key header is required.',
        'validation-failed' => 'Checkout validation failed.',
        'cart-empty' => 'Cart is empty.',
        'no-cart-found' => 'No active cart found.',
        'shipping-address-required' => 'Shipping address is required.',
        'billing-address-required' => 'Billing address is required.',
    ],

    'credit-notes' => [
        'list-retrieved' => 'Credit notes retrieved.',
        'retrieved' => 'Credit note retrieved.',
    ],

    'invoice-settings' => [
        'retrieved' => 'Invoice settings retrieved.',
        'updated' => 'Invoice settings updated.',
    ],

    'sequences' => [
        'integrity-retrieved' => 'Invoice sequence integrity report retrieved.',
    ],

    'invoice-status' => [
        'draft' => 'Draft',
        'issued' => 'Issued',
        'paid' => 'Paid',
        'partially-paid' => 'Partially Paid',
        'cancelled' => 'Cancelled',
        'credited' => 'Credited',
        'partially-credited' => 'Partially Credited',
    ],

    'invoice-series' => [
        'standard' => 'Standard',
        'credit-note' => 'Credit Note',
        'proforma' => 'Proforma',
    ],

    'invoice-numbering-reset' => [
        'never' => 'Never',
        'yearly' => 'Yearly',
        'monthly' => 'Monthly',
    ],

    'errors' => [
        'not-found' => 'Invoice not found.',
        'credit-note-not-found' => 'Credit note not found.',
        'not-cancellable' => 'Only draft or issued invoices can be cancelled.',
    ],

    'acl' => [
        'invoices' => [
            'invoices' => 'Invoices',
            'show' => 'View Invoices',
            'export' => 'Export Invoices',
        ],
    ],

    'tenant-acl' => [
        'invoices' => [
            'invoices' => 'Invoices',
            'show' => 'View Invoices',
            'issue' => 'Issue Invoices',
            'cancel' => 'Cancel Invoices',
            'export' => 'Export Invoices',
        ],
        'credit-notes' => [
            'credit-notes' => 'Credit Notes',
            'show' => 'View Credit Notes',
        ],
        'invoice-settings' => [
            'invoice-settings' => 'Invoice Settings',
            'manage' => 'Manage Invoice Settings',
        ],
    ],

    'vendor-acl' => [
        'invoices' => [
            'invoices' => 'Invoices',
            'show' => 'View Invoices',
        ],
    ],

];
