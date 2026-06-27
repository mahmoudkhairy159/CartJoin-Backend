<?php

declare(strict_types=1);

return [

    'admin' => [
        'vendor_admins' => [
            'vendor_admins' => 'Vendor Admins',
            'show' => 'Show Vendor Admins',
            'create' => 'Create a Vendor Admin',
            'update' => 'Update a Vendor Admin',
            'destroy' => 'Delete a Vendor Admin',
            'export' => 'Export Vendor Admins',
            'import' => 'Import Vendor Admins',
            'created-successfully' => 'Vendor admin created successfully',
            'updated-successfully' => 'Vendor admin updated successfully',
            'deleted-successfully' => 'Vendor admin deleted successfully',
            'is-active-updated-successfully' => 'Vendor admin status updated successfully',
            'restored-successfully' => 'Vendor admin restored successfully',
            'deactivated-failed' => 'Failed to update vendor admin status',
            'created-failed' => 'Failed to create vendor admin',
            'updated-failed' => 'Failed to update vendor admin',
            'deleted-failed' => 'Failed to delete vendor admin',
            'not-found' => 'Vendor admin not found.',
        ],

        'vendor_roles' => [
            'vendor_roles' => 'Vendor Roles',
            'show' => 'Show Vendor Roles',
            'create' => 'Create a Vendor Role',
            'update' => 'Update a Vendor Role',
            'destroy' => 'Delete a Vendor Role',
            'created-successfully' => 'Vendor role created successfully',
            'updated-successfully' => 'Vendor role updated successfully',
            'deleted-successfully' => 'Vendor role deleted successfully',
            'created-failed' => 'Failed to create vendor role',
            'updated-failed' => 'Failed to update vendor role',
            'deleted-failed' => 'Failed to delete vendor role',
        ],
    ],

    'vendor' => [
        'my_vendor' => [
            'my_vendor' => 'My Vendor Profile',
            'show' => 'View My Vendor Profile',
            'update' => 'Update My Vendor Profile',
        ],

        'vendor_staff' => [
            'vendor_staff' => 'Vendor Staff',
            'show' => 'View Staff',
            'create' => 'Create Staff Member',
            'update' => 'Update Staff Member',
            'destroy' => 'Delete Staff Member',
            'export' => 'Export Staff',
            'import' => 'Import Staff',
            'created-successfully' => 'Staff member created successfully',
            'updated-successfully' => 'Staff member updated successfully',
            'deleted-successfully' => 'Staff member deleted successfully',
            'deactivated-successfully' => 'Staff member deactivated successfully',
            'restored-successfully' => 'Staff member restored successfully',
            'not-found' => 'Staff member not found.',
        ],

        'vendor_roles' => [
            'vendor_roles' => 'Vendor Roles',
            'show' => 'View Roles',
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
        'no_vendor_admins_found' => 'No vendor admins found matching the specified criteria.',
        'failed_to_start' => 'Failed to start export process.',
    ],

];
