<?php

declare(strict_types=1);

return [
    'kinds' => ['import' => 'Import', 'export' => 'Export'],
    'statuses' => ['queued' => 'Queued', 'processing' => 'Processing', 'ready' => 'Ready', 'invalid' => 'Invalid', 'applied' => 'Applied', 'failed' => 'Failed'],
    'errors' => [
        'invalid-file' => 'Upload a UTF-8 CSV file no larger than 2 MiB.',
        'header' => 'Use the columns sku, min_quantity, price in that order.',
        'empty' => 'The file contains no price breaks.',
        'row-limit' => 'A CSV operation can contain at most 5,000 price breaks.',
        'columns' => 'This row must have three CSV fields.',
        'sku' => 'Enter a valid SKU of up to 255 characters.',
        'quantity' => 'Enter a whole minimum quantity from 1 to :max.',
        'price' => 'Enter a price from 0 to 99,999,999.99 with up to two decimal places.',
        'unknown-sku' => 'This SKU could not be found in this store. Check the exact variant SKU.',
        'unavailable-sku' => 'This SKU cannot be priced in the current store.',
        'percentage-row' => 'A blank price requires a percentage adjustment, a store-owned SKU, and a minimum quantity of 1.',
        'duplicate-break' => 'This SKU and minimum quantity already appear in the file.',
        'stale-draft' => 'The draft changed before this operation could run. Refresh the draft and try again.',
        'not-ready' => 'The dry run must finish successfully before it can be applied.',
        'access-revoked' => 'Your access to this CSV operation changed.',
        'export-sku' => 'A price break no longer has a valid SKU. Review the draft before exporting.',
        'failed' => 'The CSV operation could not be completed. Try again.',
    ],
];
