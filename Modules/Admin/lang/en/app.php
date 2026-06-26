<?php

declare(strict_types=1);

return [
    'admins' => [
        'admins' => 'Admins',
        'show' => 'Show Admins',
        'create' => 'create a Admin',
        'update' => 'update a Admin',
        'destroy' => 'delete a Admin',
        'export' => 'export Admins',
        'import' => 'import Admins',
        'created-successfully' => 'Admin created successfully',
        'updated-successfully' => 'Admin updated successfully',
        'deleted-successfully' => 'Admin deleted successfully',
        'deactivated-successfully' => 'Admin deactivated successfully',
        'deactivated-failed' => 'Admin deactivated failed',
        'is-active-updated-successfully' => 'Admin active status updated successfully',
        'not-found' => 'Admin not found',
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
        'no_admins_found' => 'No admins found matching the specified criteria.',
        'failed_to_start' => 'Failed to start export process.',
    ],
    'roles' => [
        'roles' => 'Roles',
        'show' => 'Show Roles',
        'create' => 'create a Role',
        'update' => 'update a Role',
        'destroy' => 'delete a Role',
        'created-successfully' => 'Role created successfully',
        'updated-successfully' => 'Role updated successfully',
        'deleted-successfully' => 'Role deleted successfully',
        'created-failed' => 'Role created failed',
        'updated-failed' => 'Role updated failed',
        'deleted-failed' => 'Role deleted failed',
        'not-found' => 'Role not found',
        'cannot-delete-super-admin' => 'You cannot delete the super admin role.',
    ],
];
