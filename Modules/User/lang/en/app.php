<?php

declare(strict_types=1);

return [
    'users' => [
        'store-access-revoked' => 'Customer access to this store was revoked. The shared account and purchase history are preserved.',
        'central-import-restricted' => 'Customer identity imports are platform-admin operations. Tenant operators manage store relationships only.',
        'signup-origin-immutable' => 'The registration store cannot be changed after the customer is created.',
        'users' => 'Users',
        'show' => 'Show Users',
        'create' => 'create a User',
        'update' => 'update a User',
        'destroy' => 'delete a User',
        'export' => 'export Users',
        'import' => 'import Users',
        'created-successfully' => 'User created successfully',
        'updated-successfully' => 'User updated successfully',
        'deleted-successfully' => 'User deleted successfully',
        'restored-successfully' => 'User restored successfully',
        'created-failed' => 'User created failed',
        'updated-failed' => 'User updated failed',
        'update-persistence-failed' => 'Unable to save the update. Please try again.',
        'deleted-failed' => 'User deleted failed',
        'restored-failed' => 'User restore failed',
        'delete-account-successfully' => 'Account Deleted SuccessFully',
        'delete-account-failed' => 'Failed To Delete Account',
        'data-updated-successfully' => 'User data updated successfully',
        'is-active-updated-successfully' => 'User active status updated successfully',
        'is-active-updated-failed' => 'Failed to update user active status',
        'addresses' => [
            'created-successfully' => 'Address created successfully',
            'updated-successfully' => 'Address updated successfully',
            'deleted-successfully' => 'Address deleted successfully',
            'default-shipping-set' => 'Default shipping address set successfully',
            'default-billing-set' => 'Default billing address set successfully',
            'validation' => [
                'invalid_country' => 'The selected country is invalid or inactive.',
                'invalid_state' => 'The selected state is invalid or inactive.',
                'state_country_mismatch' => 'The selected state does not belong to the selected country.',
                'invalid_city' => 'The selected city is invalid or inactive.',
                'city_state_mismatch' => 'The selected city does not belong to the selected state.',
                'city_country_mismatch' => 'The selected city does not belong to the selected country.',
            ],
        ],
    ],

    'export' => [
        'no_users_found' => 'No users found to export.',
        'failed_to_start' => 'Failed to start export process.',
        'job_dispatched' => 'Export job has been queued successfully. Processing will begin shortly.',
        'job_status_retrieved' => 'Export job status retrieved.',
        'job_not_ready' => 'Export job has not finished processing yet.',
        'job_expired' => 'Export job result is no longer available.',
    ],

    'import' => [
        'failed_to_upload' => 'Failed to upload the import file.',
        'failed_to_start' => 'Failed to start import process.',
        'job_dispatched' => 'Import job has been dispatched successfully. Processing will begin shortly.',
        'preview_job_dispatched' => 'Import preview job has been queued successfully. Processing will begin shortly.',
        'preview_completed' => 'Import preview completed. No data was saved.',
        'file' => 'Import File',
        'chunk_size' => 'Chunk Size',
        'invalid_file_type' => 'Invalid file type. Only Excel and CSV files are supported.',
        'file_too_large' => 'File size must not exceed 10MB.',
    ],

    'validation' => [
        'corporate_tenant_employee_only' => 'Corporate tenants can only have Employee users.',
        'school_tenant_student_only' => 'School tenants can only have Student users.',
    ],

];
