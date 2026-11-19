<?php

declare(strict_types=1);

return [
    'name' => 'Invoice',
    'require_quote_revision_tenants' => env('CHECKOUT_REQUIRE_QUOTE_REVISION_TENANTS', ''),
    'order_draft_storefronts' => json_decode((string) env('INVOICE_ORDER_DRAFT_STOREFRONTS', '{}'), true) ?: [],

    /**
     * Disk used to store rendered invoice/credit-note PDFs
     * (`invoices.pdf_path` / `credit_notes.pdf_path`), mirroring Payment's
     * `payment.proof_disk` convention.
     */
    'pdf_disk' => env('INVOICE_PDF_DISK', 'local'),
];
