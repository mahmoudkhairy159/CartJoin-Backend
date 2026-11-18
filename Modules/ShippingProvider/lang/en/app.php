<?php

declare(strict_types=1);

return [
    'booking-closed' => 'This shipment has already dispatched or its order is cancelled. Reuse an existing label; a new carrier booking is not allowed.',    'vendor-label-policy-updated' => 'Vendor label policy updated. Existing shipment history is preserved.',
    'vendor-label-policy-permission' => 'Manage vendor label creation policy',
    'label-has-evidence' => 'Tracking evidence depends on this label. Keep it in the shipment history.',
    'manual-label-required' => 'Upload a label file for this manual provider.',
    'provider-has-evidence' => 'This provider has tracking evidence. Deactivate it instead of deleting its history.',
    'carrier-review-required' => 'The carrier booking outcome needs review. Check existing bookings before retrying; no manual success was recorded.',
    'test-unavailable' => 'The test carrier is disabled or unavailable in this environment.',
    'webhook-invalid' => 'Invalid carrier event, timestamp or replay evidence.',
    'admin' => [
        'shipping_providers' => [
            'shipping_providers' => 'Shipping Providers',
            'show' => 'View Shipping Providers',
            'create' => 'Create Shipping Providers',
            'update' => 'Update Shipping Providers',
            'destroy' => 'Delete Shipping Providers',
            'created-successfully' => 'Shipping provider created successfully.',
            'updated-successfully' => 'Shipping provider updated successfully.',
            'deleted-successfully' => 'Shipping provider deleted successfully.',
        ],
    ],
    'tenant' => [
        'shipping_providers' => [
            'shipping_providers' => 'Shipping Providers',
            'show' => 'View Shipping Providers',
            'enable' => 'Enable/Disable Shipping Providers',
            'credentials' => 'Manage Shipping Provider Credentials',
            'destroy' => 'Detach Shipping Providers',
            'created-successfully' => 'Shipping provider enabled successfully.',
            'updated-successfully' => 'Shipping provider updated successfully.',
            'detached-successfully' => 'Shipping provider detached successfully.',
            'already-enabled' => 'This shipping provider is already enabled for your tenant.',
            'not-enabled' => 'This shipping provider is not enabled for your tenant.',
            'credentials-updated' => 'Shipping provider credentials updated successfully.',
            'activated-successfully' => 'Shipping provider activated.',
            'deactivated-successfully' => 'Shipping provider deactivated.',
        ],
        'rate_quotes' => [
            'rate_quotes' => 'Shipping Rate Quotes',
            'show' => 'View Shipping Rate Quotes',
            'create' => 'Create Shipping Rate Quotes',
            'destroy' => 'Delete Shipping Rate Quotes',
            'created-successfully' => 'Rate quote created successfully.',
            'updated-successfully' => 'Rate quote updated successfully.',
            'deleted-successfully' => 'Rate quote deleted successfully.',
        ],
        'labels' => [
            'labels' => 'Shipment Labels',
            'show' => 'View Shipment Labels',
            'create' => 'Upload Shipment Labels',
            'destroy' => 'Delete Shipment Labels',
            'created-successfully' => 'Shipment label uploaded successfully.',
            'deleted-successfully' => 'Shipment label deleted successfully.',
        ],
    ],
    'tracking' => [
        'not-found' => 'Shipment not found.',
        'no-events' => 'No tracking events available for this shipment.',
    ],
    'webhook' => [
        'accepted' => 'Webhook payload accepted.',
        'duplicate' => 'Duplicate webhook payload ignored.',
        'id-missing' => 'The X-Webhook-Id header is required.',
        'tenant-missing' => 'The webhook payload must include a tenant_id.',
        'signature-invalid' => 'Webhook signature verification failed.',
        'provider-unknown' => 'Unknown shipping provider code.',
    ],
    'carrier' => [
        'unavailable' => 'No carrier driver is bound for this provider.',
    ],
    'vendor' => [
        'labels' => [
            'labels' => 'Shipment Labels',
            'show' => 'View Shipment Labels',
            'create' => 'Purchase Shipment Labels',
            'created-successfully' => 'Shipment label created successfully.',
            'not-found' => 'Shipment label not found.',
            'purchase-disabled' => 'Vendor label purchase is not enabled for this shipping provider.',
        ],
    ],
];
