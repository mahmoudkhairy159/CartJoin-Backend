<?php

declare(strict_types=1);

return [
    'flash-sales-buyer' => [
        'label' => 'Flash sales for shoppers',
        'description' => 'Controls new storefront flash-sale exposure, new campaign publication, and new allocations.',
    ],
    'storefront-catalog-quick-filters' => [
        'label' => 'Storefront catalog quick filters',
        'description' => 'Makes catalog quick filters available to participating stores in the rollout.',
    ],
    'unknown-tenant' => 'Choose existing stores for the release audience.',
    'inactive-pilot' => 'Named pilots must be active stores. A saved rollback cannot activate an inactive or deleted pilot.',
    'conflicting-tenant' => 'A store cannot be both included and excluded.',
    'owner-expiry' => 'Provide an owner and expiry when enabling a policy.',
    'policy-unavailable' => 'This release policy is unavailable. Exposure is disabled.',
    'retired' => 'This feature flag is retired. Its saved value is available for reference.',
    'rollout-open' => 'Finish or roll back the current rollout before making this change.',
    'invalid-transition' => 'This action is unavailable in the current rollout state.',
    'stages-unapplied' => 'Apply all rollout stages before completing the release.',
    'stage-not-due' => 'No stage is due yet.',
    'stage-dwell' => 'Allow at least five minutes between rollout stages.',
    'stage-expiry' => 'Set the expiry after the stage start and the current time.',
    'deployment-off' => 'The deployment override is blocking this release.',
    'completion-cohort' => 'Completion requires an enabled rollout at 100% with no excluded stores.',
    'independent-approval' => 'An authorized administrator other than the requester must approve this action.',
    'acl' => [
        'group' => 'Feature releases',
        'show' => 'View feature releases',
        'manage' => 'Manage feature releases',
        'approve' => 'Approve feature releases',
        'emergency' => 'Disable feature releases in an emergency',
    ],
    'status' => [
        'draft' => 'Draft', 'pending_approval' => 'Pending approval', 'scheduled' => 'Scheduled',
        'rolling_out' => 'Rolling out', 'paused' => 'Paused', 'completed' => 'Completed', 'rolled_back' => 'Rolled back',
    ],
];
