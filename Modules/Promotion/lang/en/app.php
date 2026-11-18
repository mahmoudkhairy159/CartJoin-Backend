<?php

declare(strict_types=1);

return [
    'invalid-condition-payload' => 'Supply positive product or category IDs, or a positive cart threshold for this condition.',
    'invalid-reward-payload' => 'Enter a positive amount with up to two decimal places. Percentages may be at most 100.',
    'promotions' => [
        'index-success' => 'Promotions retrieved successfully.',
        'create-success' => 'Promotion created successfully.',
        'show-success' => 'Promotion retrieved successfully.',
        'update-success' => 'Promotion updated successfully.',
        'delete-success' => 'Promotion deleted successfully.',
        'activate-success' => 'Promotion activated successfully.',
        'activate-invalid-status' => 'Only draft promotions can be activated.',
        'overlap-conflict' => 'This promotion conflicts with another active promotion.',
        'status-must-be-draft-on-create' => 'A promotion must be created as a draft; activate it with the activate endpoint.',
        'status-activate-via-endpoint' => 'A promotion cannot be set to active directly; use the activate endpoint so overlap validation runs.',
        'tenant-context-missing' => 'No tenant context could be resolved for the authenticated user.',
        'not-found' => 'Promotion not found.',
    ],
    'status' => [
        'draft' => 'Draft',
        'active' => 'Active',
        'ended' => 'Ended',
        'cancelled' => 'Cancelled',
    ],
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
