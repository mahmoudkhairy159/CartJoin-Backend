<?php

declare(strict_types=1);

return [
    'commerce' => ['downgrade-blocked' => 'Resolve vendor obligations before switching to Store mode', 'marketplace-required' => 'This offer requires Marketplace mode and an approved active vendor'],

    'admin' => [
        'tenants' => [
            'tenants' => 'Stores',
            'show' => 'View stores',
            'create' => 'Create a Store',
            'update' => 'Update a Store',
            'destroy' => 'Delete store',
            'export' => 'Export stores',
            'import' => 'Import stores',
            'created-successfully' => 'Store created successfully',
            'updated-successfully' => 'Store updated successfully',
            'deleted-successfully' => 'Store deleted successfully',
            'finance-history-retained' => 'This store has financial history. Suspend it to preserve its settlement and payout records.',
            'is-active-updated-successfully' => 'Store active status updated successfully',
            'is-active-updated-failed' => 'Failed to update store active status',
        ],

        'tenant_branches' => [
            'created-successfully' => 'Store branch created successfully',
            'updated-successfully' => 'Store branch updated successfully',
            'deleted-successfully' => 'Store branch deleted successfully',
            'created-failed' => 'Failed to create store branch',
            'updated-failed' => 'Failed to update store branch',
            'deleted-failed' => 'Failed to delete store branch',
            'tenant_branches' => 'Store Branches',
            'show' => 'View store branches',
            'create' => 'Create a Store Branch',
            'update' => 'Update a Store Branch',
            'destroy' => 'Delete store branch',
            'export' => 'Export store branches',
            'import' => 'Import store branches',
            'validation' => [
                'name-already-exists' => "The branch name ':name' already exists for this store.",
                'tenant-required' => 'A tenant identifier (tenant_id or code) is required to browse branches.',
            ],
        ],
    ],

    'tenant' => [
        'my-tenant-management' => [
            'my-tenant-management' => 'Manage store details',
            'show' => 'View information',
            'store' => 'Create branch',
            'update' => 'Update information',
            'update-working-hours' => 'Update working hours',
            'update-owners' => 'Update owners',
            'destroy' => 'Delete branch',
        ],

        'notifications' => [
            'settings-retrieved' => 'Notification settings retrieved successfully',
            'settings-updated' => 'Notification settings updated successfully',
        ],

        'tenants' => [
            'updated-successfully' => 'Store updated successfully',
            'updated-failed' => 'Failed to update store',
        ],

        'tenant_branches' => [
            'created-successfully' => 'Store branch created successfully',
            'updated-successfully' => 'Store branch updated successfully',
            'deleted-successfully' => 'Store branch deleted successfully',
            'created-failed' => 'Failed to create store branch',
            'updated-failed' => 'Failed to update store branch',
            'deleted-failed' => 'Failed to delete store branch',
        ],
    ],

    'import' => [
        'file' => 'Import file',
        'chunk_size' => 'Chunk size',
        'invalid_file_type' => 'Only Excel and CSV files are allowed.',
        'file_too_large' => 'File size must not exceed 10MB.',
        'failed_to_upload' => 'Failed to store uploaded file.',
        'job_dispatched' => 'Import job has been dispatched successfully.',
        'preview_job_dispatched' => 'Import preview job has been queued successfully. Processing will begin shortly.',
        'failed_to_start' => 'Failed to start import process.',
        'preview_completed' => 'Import preview completed. No data was saved.',
    ],

    'export' => [
        'no_tenants_found' => 'No stores found matching the specified criteria.',
        'no_tenant_branches_found' => 'No store branches found matching the specified criteria.',
        'failed_to_start' => 'Failed to start export process.',
        'job_dispatched' => 'Export job has been queued successfully. Processing will begin shortly.',
        'job_status_retrieved' => 'Export job status retrieved.',
        'job_not_ready' => 'Export job has not finished processing yet.',
        'job_expired' => 'Export job result is no longer available.',
    ],

];
