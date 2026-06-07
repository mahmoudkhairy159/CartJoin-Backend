<?php

return [






    'admin' => [
        'tenants' => [
            'tenants' => 'Tenants',
            'state' => 'Tenant',
            'show' => 'Show Tenants',
            'create' => 'Create a Tenant',
            'update' => 'Update a Tenant',
            'delete' => 'Delete a Tenant',
            'destroy' => 'Destroy a Tenant',
            'export' => 'Export Tenants',
            'created-successfully' => 'Tenant created successfully',
            'updated-successfully' => 'Tenant updated successfully',
            'deleted-successfully' => 'Tenant deleted successfully',
            'restored-successfully' => 'Tenant restored successfully',
            'reordered-successfully' => 'Tenants reordered successfully',
            'force-deleted-successfully' => 'Tenant permanently deleted successfully',
            'created-failed' => 'Failed to create tenant',
            'updated-failed' => 'Failed to update tenant',
            'deleted-failed' => 'Failed to delete tenant',
            'restored-failed' => 'Failed to restore tenant',
            'working_hours' => [
                'show' => 'Show Working Hours',
            ],
            'owners' => [
                'show' => 'Show Owners',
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
        ],
        'export' => [
            'job_dispatched' => 'Export job has been dispatched successfully. You will be notified when it completes.',
            'no_tenants_found' => 'No tenants found matching the specified criteria.',
            'no_tenant_admins_found' => 'No tenant admins found matching the specified criteria.',
            'no_tenant_branches_found' => 'No tenant branches found matching the specified criteria.',
            'failed_to_start' => 'Failed to start export process.',
            'exporting' => 'Exporting data...',
            'completed' => 'Data exported successfully.',
            'summary' => [
                'total' => 'Total Items:',
                'success' => 'Successfully Exported:',
                'failed' => 'Failed to Export:',
                'errors' => 'Errors:',
            ],
            'download_template' => 'Download Export Template',
        ],
        'tenant_branches' => [
            'tenant_branches' => 'Tenant Branches',
            'show' => 'Show Tenant Branches',
            'create' => 'Create a Tenant Branch',
            'update' => 'Update a Tenant Branch',
            'delete' => 'Delete a Tenant Branch',
            'destroy' => 'Destroy a Tenant Branch',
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

        'tenant_roles' => [
            'roles' => 'Tenant Roles',
            'show' => 'Show Roles',
            'create' => 'Create a Tenant Role',
            'update' => 'Update a Tenant Role',
            'destroy' => 'Delete a Tenant Role',
        ],

        // Added section for tenant-roles as per config/acl.php @file_context_0
        'tenant-roles' => [
            'tenant-roles' => 'Tenant Roles',
            'roles' => 'Tenant Roles',
            'show' => 'Show Roles',
            'create' => 'Create a Tenant Role',
            'update' => 'Update a Tenant Role',
            'destroy' => 'Delete a Tenant Role',
            'created-successfully' => 'Tenant Role created successfully',
            'updated-successfully' => 'Tenant Role updated successfully',
            'deleted-successfully' => 'Tenant Role deleted successfully',
            'created-failed' => 'Failed to create tenant role',
            'updated-failed' => 'Failed to update tenant role',
            'deleted-failed' => 'Failed to delete tenant role',
        ],


        'tenant_admins' => [
            'tenant_admins' => 'Tenant Admins',
            'tenant_admin' => 'Tenant Admin',
            'show' => 'Show Tenant Admins',
            'create' => 'create a Tenant Admin',
            'update' => 'update a Tenant Admin',
            'delete' => 'delete a Tenant Admin',
            'destroy' => 'delete a Tenant Admin',
            'export' => 'Export Tenant Admins',
            'created-successfully' => 'Tenant Admin created successfully',
            'updated-successfully' => 'Tenant Admin updated successfully',
            'deleted-successfully' => 'Tenant Admin deleted successfully',
            'restored-successfully' => 'Tenant Admin restored successfully',
            'created-failed' => 'Tenant Admin created failed',
            'updated-failed' => 'Tenant Admin updated failed',
            'deleted-failed' => 'Tenant Admin deleted failed',
            'restored-failed' => 'Tenant Admin restore failed',
        ],

        // Added section for tenant-admins as per config/acl.php @file_context_0
        'tenant-admins' => [
            'tenant_admins' => 'Tenant Admins',
            'tenant_admin' => 'Tenant Admin',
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

    ],

    // tenant admin localization
    'tenant' => [
        'my-tenant-management' => [
            'my-tenant-management' => 'Tenant  Data Management',
            'show' => 'View Information',
            'store' => 'Create Branch',
            'update' => 'Update  Information',
            'destroy' => 'Delete Branch',
            'update_working_hours' => 'Update Working Hours',
            'update-working-hours' => 'Update Working Hours',
            'update_owners' => 'Update Owners',
            'update-owners' => 'Update Owners',
        ],
        'roles' => [
            'roles' => 'Tenant Employees Roles',
            'show' => 'View Roles',
        ],
        'tenant-roles' => [
            'tenant-roles' => 'Tenant Employees Roles',
            'show' => 'View Roles',
        ],

        'tenant_admins' => [
            'tenant_admins' => 'Tenant Employees',
            'show' => 'View Employees',
            'create' => 'Create Employee',
            'update' => 'Update Employee',
            'destroy' => 'Delete Employee',
            'export' => 'Export Employees',
            'created-successfully' => 'Employee created successfully',
            'updated-successfully' => 'Employee updated successfully',
            'deleted-successfully' => 'Employee deleted successfully',
            'created-failed' => 'Failed to create employee',
            'updated-failed' => 'Failed to update employee',
            'deleted-failed' => 'Failed to delete employee',
            'fcm-token-updated-successfully' => 'FCM Token Updated Successfully',
            'fcm-token-updated-failed' => 'FCM Tokens Updated Failed',
        ],

        'delete-account-successfully' => 'Account deleted successfully.',
        'delete-account-message' => 'Your account is marked for deletion if you want to restore your account, please contact support.',
        'delete-account-failed' => 'Failed to delete account.',
        'auth' => [
            'account-blocked' => 'Your Account Has Been Blocked',
            'account-temporarily-blocked' => 'Your account is temporarily blocked due to multiple failed login attempts. Please Try after 5 Minutes.',
            'invalid-credentials' => 'Invalid email or password',
            'account-inactive' => 'Your Account Is Inactive',
            'login-successful' => 'Logged in successfully.',
            'old-password-incorrect' => 'Old password is incorrect',
            'profile-updated' => 'Data updated successfully',
            'logout-successful' => 'Logged out successfully.',
            'token-refreshed' => 'Token refreshed successfully',
            'password-updated' => 'Password updated successfully',
            'test-token-generated' => 'Test token generated successfully',

            'otp' => [
                'greeting_message' => 'Hello! Here is your verification code.',
                'your_otp_code_is' => 'Your OTP Code is : :otp',
                'otp_code_valid_for_x_minutes' => 'This OTP Code  is valid for :minutes minutes.',
                'otp_email_subject' => 'OTP Code',
                'security_notice_title' => 'Security Notice',
                'ignore_message' => 'If you did not request this verification code, please ignore this email.',
                'footer_message' => 'This email was sent from :website. Please do not reply to this email.',
                'invalid_otp' => 'Invalid otp',
                'valid_otp' => 'Valid otp',
                'cant_resend_otp_code' => 'Cant Resend OTP Code',
                'otp_code_resend_successfully' => 'OTP Code Resend SuccessFully',
                'already_sent_otp_code' => 'otp code is already sent to your email',
            ],
            'forgotPassword' => [
                'admin_not_found' => 'Admin not found with this email address.',
                'tenantAdmin_not_found' => 'Tenant admin not found with this email address.',
                'otp_code_email_sent_successfully' => 'OTP code for reset password sent successfully',
            ],
            'resetPassword' => [
                'reset-successfully' => 'Password reset successfully',
                'reset-failed' => 'Unable to reset password. Please try again later.',
            ],
        ],
        'tenants' => [
            'tenants' => 'Tenants',
            'show' => 'View Tenants',
            'create' => 'Create Tenant',
            'update' => 'Update Tenant',
            'delete' => 'Delete Tenant',
            'created-successfully' => 'Tenant created successfully',
            'updated-successfully' => 'Tenant updated successfully',
            'deleted-successfully' => 'Tenant deleted successfully',
            'created-failed' => 'Failed to create tenant',
            'updated-failed' => 'Failed to update tenant',
            'deleted-failed' => 'Failed to delete tenant',
        ],
        'notifications' => [
            'settings-retrieved' => 'Notification settings retrieved successfully',
            'settings-updated' => 'Notification settings updated successfully',
        ],
        'tenant_users' => [
            'updated-successfully' => 'Employee updated successfully',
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
        'fcm-token-updated-successfully' => 'FCM Token Updated Successfully',
        'fcm-token-updated-failed' => 'FCM Token Update Failed',
    ],

];
