<?php

declare(strict_types=1);

return [

    'admin' => [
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
            'import' => 'Import Tenant Admins',
            'created-successfully' => 'Tenant Admin created successfully',
            'updated-successfully' => 'Tenant Admin updated successfully',
            'deleted-successfully' => 'Tenant Admin deleted successfully',
            'restored-successfully' => 'Tenant Admin restored successfully',
            'created-failed' => 'Failed to create tenant admin',
            'updated-failed' => 'Failed to update tenant admin',
            'deleted-failed' => 'Failed to delete tenant admin',
            'restored-failed' => 'Failed to restore tenant admin',
        ],
    ],

    'tenant' => [
        'roles' => [
            'roles' => 'Tenant Employees Roles',
            'show' => 'View Roles',
        ],
        // GAP-001: Tenant Owner/Admin can create and manage their own roles.
        'tenant-roles' => [
            'show' => 'View Roles',
            'create' => 'Create Role',
            'update' => 'Update Role',
            'destroy' => 'Delete Role',
            'created-successfully' => 'Role created successfully',
            'updated-successfully' => 'Role updated successfully',
            'deleted-successfully' => 'Role deleted successfully',
            'cannot-delete-in-use' => 'This role is still assigned to :count employee(s) and cannot be deleted.',
            'cannot-grant-all-permission-type' => 'You cannot grant the "all permissions" type — it exceeds your own permission ceiling.',
            'cannot-grant-permissions-beyond-grant' => 'You cannot grant permissions you do not hold yourself.',
            'privilege-actor-required' => 'An authenticated tenant admin is required to create or update a role.',
            'invalid-permissions-with-unknown' => 'The following permissions are not recognized: :keys',
            'invalid-permissions-with-non-string' => 'The following permission values are invalid: :values',
            'invalid-permissions-detailed' => 'Invalid permission values: :non_string. Unrecognized permission keys: :unknown',
        ],

        'tenant_admins' => [
            'tenant_admins' => 'Tenant Employees',
            'show' => 'View Employees',
            'create' => 'Create Employee',
            'update' => 'Update Employee',
            'destroy' => 'Delete Employee',
            'export' => 'Export Employees',
            'import' => 'Import Employees',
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
        'preview_job_dispatched' => 'Import preview job has been queued successfully. Processing will begin shortly.',
    ],

    'export' => [
        'no_tenant_admins_found' => 'No tenant admins found matching the specified criteria.',
        'failed_to_start' => 'Failed to start export process.',
        'job_dispatched' => 'Export job has been dispatched successfully.',
        'job_status_retrieved' => 'Export job status retrieved.',
        'job_not_ready' => 'Export job has not finished processing yet.',
        'job_expired' => 'Export job result is no longer available.',
    ],

    'validation' => [
        'tenant_admin_profile' => [
            'admin_id' => [
                'required' => 'Admin ID is required',
                'exists' => 'The specified admin does not exist',
            ],
            'preferred_locale' => [
                'string' => 'Preferred locale must be a string',
                'max' => 'Preferred locale cannot exceed 10 characters',
            ],
            'bio' => [
                'string' => 'Bio must be a string',
                'max' => 'Bio cannot exceed 1000 characters',
            ],
            'preferences' => [
                'array' => 'Preferences must be an array',
            ],
            'additional_information' => [
                'array' => 'Additional information must be an array',
            ],
            'date_of_birth' => [
                'date' => 'Date of birth must be a valid date',
                'before' => 'Date of birth must be before today',
            ],
            'gender' => [
                'integer' => 'Gender must be a valid integer value (1=male, 2=female, 3=other)',
                'enum' => 'Gender must be a valid integer value (1=male, 2=female, 3=other)',
            ],
            'nationality' => [
                'string' => 'Nationality must be a string',
                'max' => 'Nationality cannot exceed 100 characters',
            ],
            'national_id' => [
                'string' => 'National ID must be a string',
                'max' => 'National ID cannot exceed 50 characters',
            ],
        ],
    ],

];
