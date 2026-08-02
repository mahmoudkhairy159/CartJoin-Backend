<?php

return [
    'promotions' => [
        'index-success' => 'Promotions retrieved successfully.',
        'create-success' => 'Promotion created successfully.',
        'show-success' => 'Promotion retrieved successfully.',
        'update-success' => 'Promotion updated successfully.',
        'delete-success' => 'Promotion deleted successfully.',
        'activate-success' => 'Promotion activated successfully.',
        'activate-invalid-status' => 'Only draft promotions can be activated.',
        'overlap-conflict' => 'This promotion conflicts with another active promotion.',
        'not-found' => 'Promotion not found.',
    ],
    'status' => [
        'draft' => 'Draft',
        'active' => 'Active',
        'ended' => 'Ended',
        'cancelled' => 'Cancelled',
    ],
    'validation-error-message' => 'Validation failed.',
    'tenant' => [
        'promotions' => [
            'promotions' => 'Promotions',
            'show' => 'View Promotions',
            'create' => 'Create Promotions',
            'update' => 'Update Promotions',
            'destroy' => 'Delete Promotions',
        ],
    ],
];
