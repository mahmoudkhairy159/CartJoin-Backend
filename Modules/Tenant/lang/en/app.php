<?php

declare(strict_types=1);

return [
    'commerce' => ['downgrade-blocked' => 'Resolve vendor obligations before switching to Store mode', 'marketplace-required' => 'This offer requires Marketplace mode and an approved active vendor'],

    'admin' => [
        'tenants' => [
            'tenants' => 'Tenants',
            'show' => 'Show Tenants',
            'create' => 'Create a Tenant',
            'update' => 'Update a Tenant',
            'destroy' => 'Destroy a Tenant',
            'export' => 'Export Tenants',
            'import' => 'Import Tenants',
            'created-successfully' => 'Tenant created successfully',
            'updated-successfully' => 'Tenant updated successfully',
            'deleted-successfully' => 'Tenant deleted successfully',
            'is-active-updated-successfully' => 'Tenant active status updated successfully',
            'is-active-updated-failed' => 'Failed to update tenant active status',
        ],

        'tenant_branches' => [
            'created-successfully' => 'Tenant branch created successfully',
            'updated-successfully' => 'Tenant branch updated successfully',
            'deleted-successfully' => 'Tenant branch deleted successfully',
            'created-failed' => 'Failed to create tenant branch',
            'updated-failed' => 'Failed to update tenant branch',
            'deleted-failed' => 'Failed to delete tenant branch',
            'tenant_branches' => 'Tenant Branches',
            'show' => 'Show Tenant Branches',
            'create' => 'Create a Tenant Branch',
            'update' => 'Update a Tenant Branch',
            'destroy' => 'Destroy a Tenant Branch',
            'export' => 'Export Tenant Branches',
            'import' => 'Import Tenant Branches',
            'validation' => [
                'name-already-exists' => "The branch name ':name' already exists for this tenant.",
                'tenant-required' => 'A tenant identifier (tenant_id or code) is required to browse branches.',
            ],
        ],
    ],

    'tenant' => [
        'my-tenant-management' => [
            'my-tenant-management' => 'Tenant  Data Management',
            'show' => 'View Information',
            'store' => 'Create Branch',
            'update' => 'Update  Information',
            'update-working-hours' => 'Update Working Hours',
            'update-owners' => 'Update Owners',
            'destroy' => 'Delete Branch',
        ],

        'notifications' => [
            'settings-retrieved' => 'Notification settings retrieved successfully',
            'settings-updated' => 'Notification settings updated successfully',
        ],

        'tenants' => [
            'updated-successfully' => 'Tenant updated successfully',
            'updated-failed' => 'Failed to update tenant',
        ],

        'tenant_branches' => [
            'created-successfully' => 'Tenant branch created successfully',
            'updated-successfully' => 'Tenant branch updated successfully',
            'deleted-successfully' => 'Tenant branch deleted successfully',
            'created-failed' => 'Failed to create tenant branch',
            'updated-failed' => 'Failed to update tenant branch',
            'deleted-failed' => 'Failed to delete tenant branch',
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
        'no_tenants_found' => 'No tenants found matching the specified criteria.',
        'no_tenant_branches_found' => 'No tenant branches found matching the specified criteria.',
        'failed_to_start' => 'Failed to start export process.',
        'job_dispatched' => 'Export job has been queued successfully. Processing will begin shortly.',
        'job_status_retrieved' => 'Export job status retrieved.',
        'job_not_ready' => 'Export job has not finished processing yet.',
        'job_expired' => 'Export job result is no longer available.',
    ],

];
