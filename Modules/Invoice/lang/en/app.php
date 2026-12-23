<?php

declare(strict_types=1);

return [
    'credit-note' => ['shipping' => 'Shipping refund'],

    'credit-note-source' => [
        'refund' => 'Refund',
        'order-cancellation' => 'Order cancellation',
    ],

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
        'payment-failed' => 'Your order was created. Check its payment status before taking any further action.',
        'recover' => 'Check your previous checkout or refresh your basket before placing an order.',
        'quote-changed' => 'Your checkout total changed. Review the updated total before placing your order.',
        'contract-loyalty' => 'Remove the loyalty redemption to check out with your contracted price.',
        'quote-required' => 'Review the current total before placing your order.',
        'flash-payment-expired' => 'The flash sale payment window has expired. Start a new checkout to see current prices.',
        'flash-payment-pending' => 'Payment is still being processed or reviewed. This order cannot be cancelled yet.',
        'shipping-unavailable' => 'Shipping quotes are temporarily unavailable. Please retry.',
        'success' => 'Order placed successfully.',
        'payment-unavailable' => 'Your order was created, but payment could not be started because no payment method is available right now. Please contact support.',
        'idempotency-key-required' => 'Idempotency-Key header is required.',
        'idempotency-key-too-long' => 'Idempotency-Key header must not exceed 255 characters.',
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
        'resolve-child-orders' => 'Cancel the linked orders before voiding this invoice.',
        'not-found' => 'Invoice not found.',
        'credit-note-not-found' => 'Credit note not found.',
        'not-cancellable' => 'Only draft or issued invoices can be cancelled.',
        'not-finalizable' => 'Only a draft invoice can be finalised.',
        'not-creditable' => 'The invoice cannot be credited yet.',
    ],

    'acl' => [
        'invoices' => [
            'invoices' => 'Invoices',
            'show' => 'View invoices',
            'export' => 'Export invoices',
        ],
    ],

    'tenant-acl' => [
        'invoices' => [
            'invoices' => 'Invoices',
            'show' => 'View invoices',
            'issue' => 'Issue Invoices',
            'cancel' => 'Cancel invoices',
            'export' => 'Export invoices',
        ],
        'credit-notes' => [
            'credit-notes' => 'Credit Notes',
            'show' => 'View credit notes',
        ],
        'invoice-settings' => [
            'invoice-settings' => 'Invoice Settings',
            'manage' => 'Manage invoice settings',
        ],
    ],

    'vendor-acl' => [
        'invoices' => [
            'invoices' => 'Invoices',
            'show' => 'View invoices',
        ],
    ],

];
