<?php

return [

    'invoices' => [
        'list-retrieved' => 'Invoices retrieved.',
        'retrieved' => 'Invoice retrieved.',
        'cancelled' => 'Invoice cancelled.',
        'not-ready' => 'The invoice PDF is not ready yet.',
        'export-queued' => 'Invoice export has been queued.',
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
