<?php

declare(strict_types=1);

return [

    'admin' => [
        'currencies' => [
            'currencies' => 'Currencies',
            'show' => 'Show Currencies',
            'create' => 'Create a Currency',
            'update' => 'Update a Currency',
            'destroy' => 'Delete a Currency',
            'created-successfully' => 'Currency created successfully',
            'updated-successfully' => 'Currency updated successfully',
            'deleted-successfully' => 'Currency deleted successfully',
            'activated-successfully' => 'Currency activated successfully',
            'deactivated-successfully' => 'Currency deactivated successfully',
            'created-failed' => 'Failed to create currency',
            'updated-failed' => 'Failed to update currency',
            'deleted-failed' => 'Failed to delete currency',
            'cannot-delete-in-use' => 'This currency is referenced by :count record(s) (tenant store settings, countries, orders, or other financial data) and cannot be deleted. Deactivate it instead.',
            'not-found' => 'Currency not found.',
        ],
    ],

    'tenant' => [
        'currencies' => [
            'currencies' => 'Currencies',
            'show' => 'View Currencies',
            'not-found' => 'Currency not found.',
        ],
    ],

    'vendor' => [
        'currencies' => [
            'currencies' => 'Currencies',
            'show' => 'View Currencies',
            'not-found' => 'Currency not found.',
        ],
    ],

];
