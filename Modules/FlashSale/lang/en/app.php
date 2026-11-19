<?php

declare(strict_types=1);

return [
    'flash-sales' => [
        'created-successfully' => 'Flash sale created successfully.',
        'updated-successfully' => 'Flash sale updated successfully.',
        'deleted-successfully' => 'Flash sale deleted successfully.',
        'activated-successfully' => 'Flash sale activated successfully.',
        'scheduled-successfully' => 'Flash sale scheduled successfully.',
        'ended-successfully' => 'Flash sale ended successfully.',
        'cancelled-successfully' => 'Flash sale cancelled successfully.',
        'invalid-status-transition' => 'Invalid status transition for this flash sale.',
        'invalid-window' => 'Publication requires a start and a future end time.',
        'overlap' => 'Variant :variant is already in a published campaign during this time.',
        'vendor-terms-locked' => 'Vendor enrollment terms must be reviewed again before changing discount stacking.',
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
        'vendor-proposal-required' => 'Vendor-owned products require an approved vendor proposal.',
        'below-used-quantity' => 'The limit must cover units sold and currently held.',
    ],
    'admin' => [
        'flash_sales' => [
            'flash_sales' => 'Flash Sales',
            'show' => 'View flash sales',
            'update' => 'Update flash sales',
            'moderate' => 'Moderate Flash Sales',
        ],
    ],
    'tenant' => [
        'flash_sales' => [
            'flash_sales' => 'Flash Sales',
            'show' => 'View flash sales',
            'create' => 'Create flash sales',
            'update' => 'Update flash sales',
            'destroy' => 'Delete flash sales',
            'activate' => 'Activate flash sales',
            'end' => 'End flash sales',
            'cancel' => 'Cancel flash sales',
        ],
    ],
];
