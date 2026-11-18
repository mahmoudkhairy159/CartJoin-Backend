<?php

declare(strict_types=1);

return [
    'name' => 'Invoice',

    /**
     * Disk used to store rendered invoice/credit-note PDFs
     * (`invoices.pdf_path` / `credit_notes.pdf_path`), mirroring Payment's
     * `payment.proof_disk` convention.
     */
    'pdf_disk' => env('INVOICE_PDF_DISK', 'local'),
];
