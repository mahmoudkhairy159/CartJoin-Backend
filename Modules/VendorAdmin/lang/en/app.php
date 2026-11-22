<?php

declare(strict_types=1);

return [

    'admin' => [
        'vendor_admins' => [
            'vendor_admins' => 'Vendor Admins',
            'show' => 'View vendor admins',
            'create' => 'Create a Vendor Admin',
            'update' => 'Update a Vendor Admin',
            'destroy' => 'Delete a Vendor Admin',
            'export' => 'Export vendor admins',
            'import' => 'Import vendor admins',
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
            'show' => 'View vendor roles',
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
            'show' => 'View my vendor profile',
            'update' => 'Update my vendor profile',
        ],

        'vendor_staff' => [
            'vendor_staff' => 'Vendor Staff',
            'show' => 'View staff',
            'create' => 'Create staff member',
            'update' => 'Update staff member',
            'destroy' => 'Delete staff member',
            'export' => 'Export staff',
            'import' => 'Import staff',
            'created-successfully' => 'Staff member created successfully',
            'updated-successfully' => 'Staff member updated successfully',
            'deleted-successfully' => 'Staff member deleted successfully',
            'deactivated-successfully' => 'Staff member deactivated successfully',
            'restored-successfully' => 'Staff member restored successfully',
            'not-found' => 'Staff member not found.',

            // SEC-001: grant-ceiling / owner-protection policy denials.
            'cannot-assign-privileged-role' => 'You cannot assign an all-permissions role.',
            'cannot-assign-role-beyond-grant' => 'You cannot assign a role that grants permissions you do not have.',
            'cannot-mutate-owner' => 'Only an owner can modify another owner\'s account.',
            'cannot-mutate-more-privileged-staff' => 'You cannot modify a staff member with permissions beyond your own.',
            'cannot-change-own-security-fields' => 'You cannot change your own role, owner status, or active state.',
            'cannot-change-owner-status' => 'Only an owner can grant or revoke owner status.',
            'cannot-change-own-status' => 'You cannot change your own active state.',
            'cannot-remove-last-owner' => 'The last active owner cannot be demoted, deactivated, or removed.',
            'cannot-transfer-ownership' => 'Only a current owner can transfer their ownership to another staff member.',
            'invalid-ownership-recipient' => 'The new owner must be active and have a role that can manage staff.',
            'ownership-transferred' => 'Ownership transferred successfully.',
            'privilege-actor-required' => 'An authenticated actor is required for this action.',

            // GAP-001: vendor-team invitation flow.
            'invite' => [
                'sent-successfully' => 'Invitation sent successfully.',
                'resent-successfully' => 'Invitation resent successfully.',
                'revoked-successfully' => 'Invitation revoked successfully.',
                'accepted-successfully' => 'Invitation accepted. Your account is now active.',
                'already-staff' => 'This email is already registered for vendor staff.',
                'invalid-role' => 'The selected role does not belong to your vendor.',
                'grant-changed' => 'This invitation is no longer valid. Ask a vendor administrator to resend it.',
                'already-accepted' => 'This invitation has already been accepted.',
                'revoked' => 'This invitation has been revoked.',
                'expired' => 'This invitation has expired. Ask your vendor administrator to resend it.',
                'invalid-token' => 'This invitation link is invalid.',
                'email-subject' => 'You have been invited to join :vendor',
                'email-intro' => 'You have been invited to join the :vendor team. Click below to set your password and activate your account.',
                'email-action' => 'Accept Invitation',
                'email-expiry' => 'This invitation link expires in :hours hours.',
            ],
        ],

        'vendor_roles' => [
            'vendor_roles' => 'Vendor Roles',
            'show' => 'View roles',
            'create' => 'Create a Role',
            'update' => 'Update a Role',
            'destroy' => 'Delete a Role',
            'created-successfully' => 'Role created successfully',
            'updated-successfully' => 'Role updated successfully',
            'deleted-successfully' => 'Role deleted successfully',
            'not-found' => 'Role not found.',
            'cannot-grant-all-permission-type' => 'You cannot create an all-permissions role.',
            'cannot-grant-permissions-beyond-grant' => 'You cannot grant permissions you do not have.',
            'cannot-delete-assigned-role' => 'A role with staff assigned to it cannot be deleted.',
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
        'job_dispatched' => 'Vendor staff export has been queued.',
        'too_many_rows' => 'Filter the export to :limit staff members or fewer.',
        'failed_to_start' => 'Failed to start export process.',
    ],

];
