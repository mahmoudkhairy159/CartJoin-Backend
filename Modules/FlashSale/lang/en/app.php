<?php

declare(strict_types=1);

return [
    'flash-sales' => [
        'created-successfully' => 'Flash sale created successfully.',
        'updated-successfully' => 'Flash sale updated successfully.',
        'deleted-successfully' => 'Flash sale deleted successfully.',
        'activated-successfully' => 'Flash sale activated successfully.',
        'ended-successfully' => 'Flash sale ended successfully.',
        'cancelled-successfully' => 'Flash sale cancelled successfully.',
        'invalid-status-transition' => 'Invalid status transition for this flash sale.',
        'status' => [
            'draft' => 'Draft',
            'active' => 'Active',
            'ended' => 'Ended',
            'cancelled' => 'Cancelled',
        ],
    ],
    'flash-sale-products' => [
        'created-successfully' => 'Product added to flash sale successfully.',
        'deleted-successfully' => 'Product removed from flash sale successfully.',
        'already-exists' => 'This variant is already enrolled in the flash sale.',
        'sale-price-must-be-lower' => 'The sale price must be lower than the variant\'s regular price.',
        'variant-in-active-flash-sale' => 'This variant is already enrolled in an active flash sale.',
    ],
    'admin' => [
        'flash_sales' => [
            'flash_sales' => 'Flash Sales',
            'show' => 'View Flash Sales',
            'update' => 'Update Flash Sales',
        ],
    ],
    'tenant' => [
        'flash_sales' => [
            'flash_sales' => 'Flash Sales',
            'show' => 'View Flash Sales',
            'create' => 'Create Flash Sales',
            'update' => 'Update Flash Sales',
            'destroy' => 'Delete Flash Sales',
            'activate' => 'Activate Flash Sales',
            'end' => 'End Flash Sales',
            'cancel' => 'Cancel Flash Sales',
        ],
    ],
];
