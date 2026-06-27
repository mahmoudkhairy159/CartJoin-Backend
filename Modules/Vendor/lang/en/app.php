<?php

declare(strict_types=1);

return [

    'admin' => [
        'vendors' => [
            'vendors' => 'Vendors',
            'show' => 'Show Vendors',
            'create' => 'Create a Vendor',
            'update' => 'Update a Vendor',
            'destroy' => 'Delete a Vendor',
            'export' => 'Export Vendors',
            'import' => 'Import Vendors',
            'created-successfully' => 'Vendor created successfully',
            'updated-successfully' => 'Vendor updated successfully',
            'deleted-successfully' => 'Vendor deleted successfully',
            'is-active-updated-successfully' => 'Vendor status updated successfully',
            'deactivated-failed' => 'Failed to update vendor status',
            'created-failed' => 'Failed to create vendor',
            'updated-failed' => 'Failed to update vendor',
            'deleted-failed' => 'Failed to delete vendor',
            'not-found' => 'Vendor not found.',
        ],

        'tenant_vendors' => [
            'tenant_vendors' => 'Tenant Vendors',
            'show' => 'Show Tenant Vendors',
            'approve' => 'Approve Vendor',
            'suspend' => 'Suspend Vendor',
            'reject' => 'Reject Vendor',
            'commission_update' => 'Update Commission',
            'approved-successfully' => 'Vendor approved successfully',
            'suspended-successfully' => 'Vendor suspended successfully',
            'rejected-successfully' => 'Vendor rejected successfully',
            'commission-updated-successfully' => 'Vendor commission updated successfully',
            'pending-successfully' => 'Vendor status reset to pending successfully',
            'not-found' => 'Tenant vendor association not found.',
        ],
    ],

    'tenant' => [
        'vendors' => [
            'vendors' => 'Marketplace Vendors',
            'show' => 'View Vendors',
            'approve' => 'Approve Vendor',
            'suspend' => 'Suspend Vendor',
            'reject' => 'Reject Vendor',
            'commission_update' => 'Update Commission',
            'approved-successfully' => 'Vendor approved successfully',
            'suspended-successfully' => 'Vendor suspended successfully',
            'rejected-successfully' => 'Vendor rejected successfully',
            'commission-updated-successfully' => 'Vendor commission updated successfully',
            'not-found' => 'Vendor not found on your marketplace.',
        ],
    ],

    'vendor' => [
        'vendors' => [
            'updated-successfully' => 'Vendor profile updated successfully',
            'updated-failed' => 'Failed to update vendor profile',
            'not-found' => 'Vendor not found.',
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
        'no_vendors_found' => 'No vendors found matching the specified criteria.',
        'failed_to_start' => 'Failed to start export process.',
    ],

];
