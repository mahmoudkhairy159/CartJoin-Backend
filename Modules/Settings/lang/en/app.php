<?php

declare(strict_types=1);

return [
    'revisions' => [
        'invalid' => 'Supply a valid settings revision.',
        'conflict' => 'These settings changed. Reload to review the latest values before saving again.',
        'cannot-restore' => 'This change has no settings that can be restored here.',
        'restored' => 'The previous settings were restored.',
    ],

    'platform-settings' => [
        'updated-successfully' => 'Platform settings updated successfully',
        'updated-failed' => 'Failed to update platform settings',
    ],

    'tenant-settings' => [
        'updated-successfully' => 'Store settings updated successfully',
        'updated-failed' => 'Failed to update store settings',
        'imported-successfully' => 'Store settings imported successfully',
        'imported-failed' => 'Failed to import store settings',
    ],

    'feature-flags' => [
        'updated-successfully' => 'Feature flag updated successfully',
        'updated-failed' => 'Failed to update feature flag',
    ],

    'validation' => [
        'invalid-payment-providers' => 'Use a comma-separated list of supported payment providers (:providers), or leave it blank.',
        'unknown-key' => 'The setting key ":key" is not registered.',
        'unknown-flag' => 'The feature flag ":key" is not registered.',
        'ambiguous-flag-scope' => 'Specify the platform or a tenant when updating this feature flag.',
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
            'tenant-settings' => 'Store Settings',
            'show' => 'View store settings',
            'manage' => 'Manage store settings',
            'export' => 'Export store settings',
            'import' => 'Import store settings',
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
            'show' => 'View my store terms',
        ],
    ],

];
