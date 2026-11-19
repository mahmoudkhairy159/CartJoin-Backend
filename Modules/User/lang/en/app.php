<?php

declare(strict_types=1);

return [
    'users' => [
        'store-access-revoked' => 'Customer access to this store was revoked. The shared account and purchase history are preserved.',
        'central-import-restricted' => 'Customer identity imports are platform-admin operations. Store operators manage store relationships only.',
        'signup-origin-immutable' => 'The registration store cannot be changed after the customer is created.',
        'users' => 'Customers',
        'show' => 'View customers',
        'create' => 'Create a Customer',
        'update' => 'Update a Customer',
        'destroy' => 'Delete a Customer',
        'export' => 'Export Customers',
        'import' => 'Import Customers',
        'created-successfully' => 'Customer created successfully',
        'updated-successfully' => 'Customer updated successfully',
        'deleted-successfully' => 'Customer deleted successfully',
        'restored-successfully' => 'Customer restored successfully',
        'created-failed' => 'Failed to create the customer',
        'updated-failed' => 'Failed to update the customer',
        'update-persistence-failed' => 'Unable to save the update. Please try again.',
        'deleted-failed' => 'Failed to delete the customer',
        'restored-failed' => 'Failed to restore the customer',
        'delete-account-successfully' => 'Account deleted successfully',
        'delete-account-failed' => 'Failed to delete the account',
        'data-updated-successfully' => 'Customer data updated successfully',
        'is-active-updated-successfully' => 'Customer active status updated successfully',
        'is-active-updated-failed' => 'Failed to update customer active status',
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
        'no_users_found' => 'No customers found to export.',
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
        'file' => 'Import file',
        'chunk_size' => 'Chunk Size',
        'invalid_file_type' => 'Invalid file type. Only Excel and CSV files are supported.',
        'file_too_large' => 'File size must not exceed 10MB.',
    ],

    'validation' => [
        'corporate_tenant_employee_only' => 'Company stores can only have employee accounts.',
        'school_tenant_student_only' => 'School stores can only have student accounts.',
    ],

];
