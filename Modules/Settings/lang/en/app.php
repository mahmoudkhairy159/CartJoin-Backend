<?php

declare(strict_types=1);

return [

    'platform-settings' => [
        'updated-successfully' => 'Platform settings updated successfully',
        'updated-failed' => 'Failed to update platform settings',
    ],

    'tenant-settings' => [
        'updated-successfully' => 'Tenant settings updated successfully',
        'updated-failed' => 'Failed to update tenant settings',
        'imported-successfully' => 'Tenant settings imported successfully',
        'imported-failed' => 'Failed to import tenant settings',
    ],

    'feature-flags' => [
        'updated-successfully' => 'Feature flag updated successfully',
        'updated-failed' => 'Failed to update feature flag',
    ],

    'validation' => [
        'invalid-payment-providers' => 'Use a comma-separated list of supported payment providers (:providers), or leave it blank.',
        'unknown-key' => 'The setting key ":key" is not registered.',
        'unknown-flag' => 'The feature flag ":key" is not registered.',
        'not-tenant-writable' => 'The setting ":key" can only be changed by a platform administrator.',
        'empty-payload' => 'At least one setting must be supplied.',
        'import-ambiguous-source' => 'Supply either "settings" or "source_tenant_id", not both.',
        'import-version-unsupported' => 'Payload version :version is newer than the supported version :supported.',
        'shipping-origin-incomplete' => 'The shipping origin must be supplied as a complete country, state and city.',
        'shipping-origin-orphan' => 'The shipping origin state and city must be cleared together with the country.',
        'state-not-in-country' => 'The selected state does not belong to the selected country.',
        'city-not-in-state' => 'The selected city does not belong to the selected state.',
        'city-not-in-country' => 'The selected city does not belong to the selected country.',
    ],

    'acl' => [
        'platform-settings' => [
            'platform-settings' => 'Platform Settings',
            'show' => 'View platform settings',
            'manage' => 'Manage platform settings',
        ],
        'tenant-settings' => [
            'tenant-settings' => 'Tenant Settings',
            'show' => 'View tenant settings',
            'manage' => 'Manage tenant settings',
            'export' => 'Export tenant settings',
            'import' => 'Import tenant settings',
        ],
        'feature-flags' => [
            'feature-flags' => 'Feature Flags',
            'show' => 'View feature flags',
            'manage' => 'Manage feature flags',
        ],
    ],

    'tenant-acl' => [
        'settings' => [
            'settings' => 'Settings',
            'show' => 'View my settings',
            'manage' => 'Manage my settings',
            'export' => 'Export my settings',
        ],
    ],

    'vendor-acl' => [
        'settings' => [
            'settings' => 'Settings',
            'show' => 'View my tenant terms',
        ],
    ],

];
