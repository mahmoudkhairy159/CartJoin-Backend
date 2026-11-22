<?php

declare(strict_types=1);

return [

    'admin' => [
        'vendors' => [
            'vendors' => 'Vendors',
            'show' => 'View vendors',
            'create' => 'Create a Vendor',
            'update' => 'Update a Vendor',
            'destroy' => 'Delete a Vendor',
            'export' => 'Export vendors',
            'import' => 'Import vendors',
            'created-successfully' => 'Vendor created successfully',
            'updated-successfully' => 'Vendor updated successfully',
            'deleted-successfully' => 'Vendor deleted successfully',
            'is-active-updated-successfully' => 'Vendor status updated successfully',
            'deactivated-failed' => 'Failed to update vendor status',
            'created-failed' => 'Failed to create vendor',
            'updated-failed' => 'Failed to update vendor',
            'deleted-failed' => 'Failed to delete vendor',
            'delete-retained-records' => 'Deactivate this vendor to preserve its linked records and transaction history.',
            'not-found' => 'Vendor not found.',
        ],

        'tenant_vendors' => [
            'tenant_vendors' => 'Store Vendors',
            'show' => 'View store vendors',
            'create' => 'Onboard Vendor onto Store',
            'approve' => 'Approve vendor',
            'vendor-inactive' => 'Activate the vendor before approving its store participation.',
            'owner-required' => 'Create or restore an active vendor owner with staff management permissions before approving participation.',
            'suspend' => 'Suspend Vendor',
            'pending' => 'Reset Vendor to Pending',
            'reject' => 'Reject vendor',
            'commission_update' => 'Update commission',
            'created-successfully' => 'The vendor was added to the store.',
            'approved-successfully' => 'Vendor approved successfully',
            'suspended-successfully' => 'Vendor suspended successfully',
            'rejected-successfully' => 'Vendor rejected successfully',
            'commission-updated-successfully' => 'Vendor commission updated successfully',
            'pending-successfully' => 'Vendor status reset to pending successfully',
            'active-limit-reached' => 'This store has reached the limit of :limit approved vendor links.',
            'invalid-transition' => 'This status transition is not allowed.',
            'duplicate-association' => 'This vendor is already associated with the store.',
            'not-found' => 'Store vendor association not found.',
        ],

        'vendor_documents' => [
            'vendor_documents' => 'Vendor Documents',
            'show' => 'View vendor documents',
            'create' => 'Upload a Vendor Document',
            'update' => 'Update a Vendor Document',
            'destroy' => 'Delete a Vendor Document',
            'approve' => 'Approve vendor document',
            'reject' => 'Reject vendor document',
            'created-successfully' => 'Vendor document created successfully',
            'updated-successfully' => 'Vendor document updated successfully',
            'deleted-successfully' => 'Vendor document deleted successfully',
            'approved-successfully' => 'Vendor document approved successfully',
            'rejected-successfully' => 'Vendor document rejected successfully',
            'not-found' => 'Vendor document not found.',
        ],

        'vendor_payout_accounts' => [
            'vendor_payout_accounts' => 'Vendor Payout Accounts',
            'show' => 'View vendor payout accounts',
            'create' => 'Create a Vendor Payout Account',
            'update' => 'Update a Vendor Payout Account',
            'destroy' => 'Delete a Vendor Payout Account',
            'verify' => 'Verify Vendor Payout Account',
            'created-successfully' => 'Vendor payout account created successfully',
            'updated-successfully' => 'Vendor payout account updated successfully',
            'deleted-successfully' => 'Vendor payout account deleted successfully',
            'verified-successfully' => 'Vendor payout account verified successfully',
            'destination-changed' => 'The payout destination has changed. Reload the account and review the current destination.',
            'verification-already-recorded' => 'Verification was already recorded for this destination. Reload the account to see its current status.',
            'verification-evidence-required' => 'Destination verification requires an evidence reference and an authenticated reviewer.',
            'unapproved-relationship' => 'The vendor must have an approved relationship with this tenant.',
            'unverified-successfully' => 'Vendor payout account verification removed successfully',
            'duplicate-account' => 'A payout account already exists for this vendor and store.',
            'not-found' => 'Vendor payout account not found.',
        ],
    ],

    'tenant' => [
        'vendors' => [
            'vendors' => 'Marketplace Vendors',
            'show' => 'View vendors',
            'approve' => 'Approve vendor',
            'suspend' => 'Suspend Vendor',
            'reject' => 'Reject vendor',
            'commission_update' => 'Update commission',
            'approved-successfully' => 'Vendor approved successfully',
            'suspended-successfully' => 'Vendor suspended successfully',
            'rejected-successfully' => 'Vendor rejected successfully',
            'commission-updated-successfully' => 'Vendor commission updated successfully',
            'invalid-transition' => 'This status transition is not allowed.',
            'not-found' => 'Vendor not found on your marketplace.',
        ],

        'vendor_payout_accounts' => [
            'vendor_payout_accounts' => 'Vendor Payout Accounts',
            'show' => 'View vendor payout accounts',
            'not-found' => 'Vendor payout account not found on your marketplace.',
        ],
    ],

    'vendor' => [
        'vendors' => [
            'updated-successfully' => 'Vendor profile updated successfully',
            'updated-failed' => 'Failed to update vendor profile',
            'not-found' => 'Vendor not found.',
        ],

        'vendor_documents' => [
            'vendor_documents' => 'Vendor Documents',
            'show' => 'View vendor documents',
            'create' => 'Upload a Vendor Document',
            'created-successfully' => 'Vendor document uploaded successfully',
            'not-found' => 'Vendor document not found.',
        ],

        'vendor_payout_accounts' => [
            'vendor_payout_accounts' => 'Vendor Payout Accounts',
            'show' => 'View vendor payout accounts',
            'create' => 'Create a Vendor Payout Account',
            'update' => 'Update a Vendor Payout Account',
            'destroy' => 'Delete a Vendor Payout Account',
            'created-successfully' => 'Vendor payout account created successfully',
            'updated-successfully' => 'Vendor payout account updated successfully',
            'deleted-successfully' => 'Vendor payout account deleted successfully',
            'duplicate-account' => 'A payout account already exists for this vendor and store.',
            'not-found' => 'Vendor payout account not found.',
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
        'no_vendors_found' => 'No vendors found matching the specified criteria.',
        'failed_to_start' => 'Failed to start export process.',
        'job_dispatched' => 'Export job has been queued successfully. Processing will begin shortly.',
        'job_status_retrieved' => 'Export job status retrieved.',
        'job_not_ready' => 'Export job has not finished processing yet.',
        'job_expired' => 'Export job result is no longer available.',
    ],

];
