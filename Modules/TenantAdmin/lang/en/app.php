<?php

declare(strict_types=1);

return [
    'staff' => [
        'last-owner' => 'Transfer ownership before removing or disabling the last active owner.',
        'account-tenant-immutable' => 'Create a separate staff account for the destination store.',
        'single-owner' => 'Choose one owner.',
        'owner-must-be-eligible' => 'Choose an active, unblocked staff member with full store permissions.',
        'owner-role-protected' => 'Transfer ownership before reducing the permissions of the owner role.',
        'ownership-transferred' => 'Store ownership transferred.',
        'invitation-exists' => 'A pending invitation already uses this email address or phone number.',
        'invitation-invalid' => 'This invitation is unavailable. Ask a store manager for a new invitation.',
        'identity-exists' => 'A staff account already uses this email address or phone number.',
        'identity-ambiguous' => 'The supplied contact details match different staff accounts.',
        'invitation-revoked' => 'Staff invitation revoked.',
        'invitation-accepted' => 'Invitation accepted. You can now sign in.',
        'invitation-subject' => 'You are invited to join :tenant',
        'invitation-content' => ':tenant has invited you to join its staff. Open the invitation to choose your password.',
        'invitation-open' => 'Accept invitation',
    ],

    'admin' => [
        'tenant_roles' => [
            'roles' => 'Store Roles',
            'show' => 'View roles',
            'create' => 'Create a Store Role',
            'update' => 'Update a Store Role',
            'destroy' => 'Delete a Store Role',
        ],

        // CRUD messages used by TenantRoleController (kebab-case keys)
        'tenant-roles' => [
            'created-successfully' => 'Store Role created successfully',
            'updated-successfully' => 'Store Role updated successfully',
            'deleted-successfully' => 'Store Role deleted successfully',
            'created-failed' => 'Failed to create store role',
            'updated-failed' => 'Failed to update store role',
            'deleted-failed' => 'Failed to delete store role',
        ],

        'tenant_admins' => [
            'tenant_admins' => 'Store Admins',
            'show' => 'View store admins',
            'create' => 'Create a Store Admin',
            'update' => 'Update a Store Admin',
            'destroy' => 'Delete a Store Admin',
            'export' => 'Export store admins',
            'import' => 'Import store admins',
            'created-successfully' => 'Store Admin created successfully',
            'updated-successfully' => 'Store Admin updated successfully',
            'deleted-successfully' => 'Store Admin deleted successfully',
            'restored-successfully' => 'Store Admin restored successfully',
            'created-failed' => 'Failed to create store admin',
            'updated-failed' => 'Failed to update store admin',
            'deleted-failed' => 'Failed to delete store admin',
            'restored-failed' => 'Failed to restore store admin',
        ],
    ],

    'tenant' => [
        'roles' => [
            'roles' => 'Store staff roles',
            'show' => 'View roles',
        ],
        // GAP-001: Tenant Owner/Admin can create and manage their own roles.
        'tenant-roles' => [
            'show' => 'View roles',
            'create' => 'Create role',
            'update' => 'Update role',
            'destroy' => 'Delete role',
            'created-successfully' => 'Role created successfully',
            'updated-successfully' => 'Role updated successfully',
            'deleted-successfully' => 'Role deleted successfully',
            'cannot-delete-in-use' => 'This role is still assigned to :count employee(s) and cannot be deleted.',
            'cannot-grant-all-permission-type' => 'You cannot grant the "all permissions" type — it exceeds your own permission ceiling.',
            'cannot-grant-permissions-beyond-grant' => 'You cannot grant permissions you do not hold yourself.',
            'privilege-actor-required' => 'An authenticated store admin is required to create or update a role.',
            'invalid-permissions-with-unknown' => 'The following permissions are not recognized: :keys',
            'invalid-permissions-with-non-string' => 'The following permission values are invalid: :values',
            'invalid-permissions-detailed' => 'Invalid permission values: :non_string. Unrecognized permission keys: :unknown',
        ],

        'tenant_admins' => [
            'tenant_admins' => 'Store Employees',
            'show' => 'View employees',
            'create' => 'Create employee',
            'update' => 'Update employee',
            'destroy' => 'Delete employee',
            'export' => 'Export employees',
            'import' => 'Import employees',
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
        'no_tenant_admins_found' => 'No store admins found matching the specified criteria.',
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
