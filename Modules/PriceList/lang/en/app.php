<?php

declare(strict_types=1);

return [
    'user-groups' => [
        'archived' => 'This customer group is archived.',
        'archived-successfully' => 'Customer group archived.',
        'invalid-members' => 'Select customers who belong to this store.',
        'created-successfully' => 'Customer group created successfully.',
        'updated-successfully' => 'Customer group updated successfully.',
        'deleted-successfully' => 'Customer group deleted successfully.',
        'price-lists-reference-group' => 'This customer group is referenced by a price list or its publication history.',
        'members-added' => 'Members added to the group successfully.',
        'member-removed' => 'Member removed from the group successfully.',
    ],
    'price-lists' => [
        'created-successfully' => 'Price list created successfully.',
        'updated-successfully' => 'Price list updated successfully.',
        'deleted-successfully' => 'Price list deleted successfully.',
        'items-synced' => 'Price list items synced successfully.',
        'item-deleted' => 'Price list item deleted successfully.',
        'revision-conflict' => 'This price list has changed. Reload it before saving your changes.',
        'currency-locked' => 'The currency cannot change while the price list has items.',
        'invalid-variant' => 'The selected variant is unavailable for this price list.',
        'duplicate-variant' => 'The selected variant already has a price in this list.',
        'audience-tenant-wide' => 'All shoppers',
        'audience-customer-group' => 'Customer group',
        'audience-required' => 'Choose who can use this price list.',
        'invalid-group' => 'Choose a customer group from this store.',
        'public-audience-group' => 'A price list for all shoppers cannot be assigned to a customer group.',
        'invalid-window' => 'The end date must be on or after the start date.',
    ],
    'versions' => [
        'legacy-writer' => 'Open Versions to edit this price list.',
        'duplicate-tier' => 'A price break for this variant and quantity already exists.',
        'percent-item' => 'A percentage-only item must be store-owned, start at quantity one, and have a configured percentage adjustment.',
        'included-items' => 'Remove percentage-only items before clearing the adjustment.',
        'draft-changed' => 'The draft changed. Open the current draft before applying this update.',
        'activation-past' => 'Choose a future publication time or publish now.',
        'activation-conflict' => 'A version is already scheduled at that time.',
        'inactive-currency' => 'Choose an active currency for publication.',
        'activation-after-end' => 'The version must activate before its validity window ends.',
        'empty-publication' => 'Add a price break before enabling this version.',
        'cannot-cancel' => 'Only future scheduled versions can be cancelled.',
    ],
    'admin' => [
        'user_groups' => [
            'user_groups' => 'Customer groups',
            'show' => 'View customer groups',
        ],
        'price_lists' => [
            'price_lists' => 'Price Lists',
            'show' => 'View price lists',
        ],
    ],
    'tenant' => [
        'user_groups' => [
            'user_groups' => 'Customer groups',
            'show' => 'View customer groups',
            'create' => 'Create customer groups',
            'update' => 'Update customer groups',
            'destroy' => 'Delete customer groups',
            'manage_members' => 'Manage group members',
        ],
        'price_lists' => [
            'price_lists' => 'Price Lists',
            'show' => 'View price lists',
            'create' => 'Create price lists',
            'update' => 'Update price lists',
            'destroy' => 'Delete price lists',
            'manage_items' => 'Manage price list items',
            'publish' => 'Publish price list versions',
        ],
    ],
];
