<?php

declare(strict_types=1);

return [

    'admin' => [
        'tenants' => [
            'tenants' => 'Tenants',
            'show' => 'Show Tenants',
            'create' => 'Create a Tenant',
            'update' => 'Update a Tenant',
            'destroy' => 'Destroy a Tenant',
            'export' => 'Export Tenants',
            'created-successfully' => 'Tenant created successfully',
            'updated-successfully' => 'Tenant updated successfully',
            'deleted-successfully' => 'Tenant deleted successfully',
            'is-active-updated-successfully' => 'Tenant active status updated successfully',
            'is-active-updated-failed' => 'Failed to update tenant active status',
        ],

        'tenant_roles' => [
            'roles' => 'Tenant Roles',
            'show' => 'Show Roles',
            'create' => 'Create a Tenant Role',
            'update' => 'Update a Tenant Role',
            'destroy' => 'Delete a Tenant Role',
        ],

        // CRUD messages used by TenantRoleController (kebab-case keys)
        'tenant-roles' => [
            'created-successfully' => 'Tenant Role created successfully',
            'updated-successfully' => 'Tenant Role updated successfully',
            'deleted-successfully' => 'Tenant Role deleted successfully',
            'created-failed' => 'Failed to create tenant role',
            'updated-failed' => 'Failed to update tenant role',
            'deleted-failed' => 'Failed to delete tenant role',
        ],

        'tenant_admins' => [
            'tenant_admins' => 'Tenant Admins',
            'show' => 'Show Tenant Admins',
            'create' => 'Create a Tenant Admin',
            'update' => 'Update a Tenant Admin',
            'destroy' => 'Delete a Tenant Admin',
            'export' => 'Export Tenant Admins',
            'created-successfully' => 'Tenant Admin created successfully',
            'updated-successfully' => 'Tenant Admin updated successfully',
            'deleted-successfully' => 'Tenant Admin deleted successfully',
            'restored-successfully' => 'Tenant Admin restored successfully',
            'created-failed' => 'Failed to create tenant admin',
            'updated-failed' => 'Failed to update tenant admin',
            'deleted-failed' => 'Failed to delete tenant admin',
            'restored-failed' => 'Failed to restore tenant admin',
        ],

        'tenant_branches' => [
            'created-successfully' => 'Tenant branch created successfully',
            'updated-successfully' => 'Tenant branch updated successfully',
            'deleted-successfully' => 'Tenant branch deleted successfully',
            'created-failed' => 'Failed to create tenant branch',
            'updated-failed' => 'Failed to update tenant branch',
            'deleted-failed' => 'Failed to delete tenant branch',
            'validation' => [
                'name-already-exists' => "The branch name ':name' already exists for this tenant.",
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
        'roles' => [
            'roles' => 'Tenant Employees Roles',
            'show' => 'View Roles',
        ],
        'tenant-roles' => [
            'show' => 'View Roles',
        ],

        'tenant_admins' => [
            'tenant_admins' => 'Tenant Employees',
            'show' => 'View Employees',
            'create' => 'Create Employee',
            'update' => 'Update Employee',
            'destroy' => 'Delete Employee',
            'export' => 'Export Employees',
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

        'tenant_users' => [
            'created-successfully' => 'Employee created successfully',
            'updated-successfully' => 'Employee updated successfully',
            'deleted-successfully' => 'Employee deleted successfully',
            'created-failed' => 'Failed to create employee',
            'updated-failed' => 'Failed to update employee',
            'deleted-failed' => 'Failed to delete employee',
            'deactivated-successfully' => 'Employee deactivated successfully',
            'deactivated-failed' => 'Failed to deactivate employee',
            'not-found' => 'Employee not found.',
        ],
    ],

    'import' => [
        'file' => 'Import file',
        'chunk_size' => 'Chunk size',
        'invalid_file_type' => 'Only Excel and CSV files are allowed.',
        'file_too_large' => 'File size must not exceed 10MB.',
        'failed_to_upload' => 'Failed to store uploaded file.',
        'job_dispatched' => 'Import job has been dispatched successfully.',
        'failed_to_start' => 'Failed to start import process.',
        'preview_completed' => 'Import preview completed. No data was saved.',
    ],

    'export' => [
        'no_tenants_found' => 'No tenants found matching the specified criteria.',
        'no_tenant_admins_found' => 'No tenant admins found matching the specified criteria.',
        'no_tenant_branches_found' => 'No tenant branches found matching the specified criteria.',
        'failed_to_start' => 'Failed to start export process.',
    ],

];
