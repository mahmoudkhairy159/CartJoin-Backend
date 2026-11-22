<?php

declare(strict_types=1);

return [
    'support-access' => 'Open read-only tenant support sessions',
    'status' => ['draft' => 'Draft', 'active' => 'Active', 'closing' => 'Closing', 'archived' => 'Archived'],
    'invalid-transition' => 'This branch cannot move to the requested state.',
    'replace-default' => 'Choose another default branch before closing this branch.',
    'default-must-be-active' => 'The default branch must be active.',
    'archive-blocked' => 'Resolve stock, reservations, and open orders before archiving this branch.',
    'delete-blocked' => 'Only draft or archived branches without linked inventory or order history can be deleted.',
    'assign-staff' => 'Assign staff to branches',
    'permissions' => ['name' => 'Branches', 'show' => 'View branches', 'create' => 'Create branches',
        'update' => 'Edit branch details', 'destroy' => 'Delete branches', 'lifecycle' => 'Manage branch lifecycle'],
    'staff-scope-required' => 'This action requires tenant-wide access.',
    'owner-transfer-required' => 'Request an ownership transfer and have the new owner accept it.',
    'import-code-required' => 'Enter a store code when the contact already belongs to a store.',
];
