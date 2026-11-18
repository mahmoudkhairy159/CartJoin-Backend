<?php

declare(strict_types=1);

return [
    'fulfillment' => [
        'states' => ['draft' => 'Packing draft', 'sealed' => 'Packing confirmed'],
        'actions' => ['saved' => 'Packing draft saved', 'sealed' => 'Complete packing confirmed',
            'reopened' => 'Packing reopened for correction', 'parcel_voided' => 'Unused parcel voided'],
        'actors' => ['platform' => 'Platform team', 'tenant' => 'Store team', 'vendor' => 'Vendor team',
            'system' => 'System', 'unknown' => 'Unresolved actor'],
    ],
    'admin' => [
        'shipments' => [
            'shipments' => 'Shipments',
            'show' => 'View Shipments',
        ],
    ],
    'tenant' => [
        'zones' => [
            'zones' => 'Shipping Zones',
            'show' => 'View Shipping Zones',
            'create' => 'Create Shipping Zones',
            'update' => 'Update Shipping Zones',
            'destroy' => 'Delete Shipping Zones',
            'created-successfully' => 'Shipping zone created successfully.',
            'updated-successfully' => 'Shipping zone updated successfully.',
            'deleted-successfully' => 'Shipping zone deleted successfully.',
        ],
        'methods' => [
            'methods' => 'Shipping Methods',
            'show' => 'View Shipping Methods',
            'create' => 'Create Shipping Methods',
            'update' => 'Update Shipping Methods',
            'destroy' => 'Delete Shipping Methods',
            'created-successfully' => 'Shipping method created successfully.',
            'updated-successfully' => 'Shipping method updated successfully.',
            'deleted-successfully' => 'Shipping method deleted successfully.',
        ],
        'rates' => [
            'rates' => 'Shipping Rates',
            'show' => 'View Shipping Rates',
            'create' => 'Create Shipping Rates',
            'update' => 'Update Shipping Rates',
            'destroy' => 'Delete Shipping Rates',
            'created-successfully' => 'Shipping rate created successfully.',
            'updated-successfully' => 'Shipping rate updated successfully.',
            'deleted-successfully' => 'Shipping rate deleted successfully.',
        ],
        'shipments' => [
            'shipments' => 'Shipments',
            'show' => 'View Shipments',
            'update' => 'Update Shipments',
            'tracking' => 'Manage Shipment Tracking',
            'events' => 'Post Shipment Events',
            'updated-successfully' => 'Shipment updated successfully.',
            'tracking-added' => 'Tracking information added successfully.',
            'event-added' => 'Shipment event added successfully.',
        ],
    ],
    'vendor' => [
        'shipments' => [
            'shipments' => 'My Shipments',
            'show' => 'View My Shipments',
            'create' => 'Create Shipments',
            'tracking' => 'Manage Shipment Tracking',
            'events' => 'Post Shipment Events',
            'created-successfully' => 'Shipment created successfully.',
            'updated-successfully' => 'Shipment updated successfully.',
            'tracking-added' => 'Tracking information added successfully.',
            'event-added' => 'Shipment event added successfully.',
        ],
    ],
    'user' => [
        'shipments' => [
            'shipments' => 'My Shipments',
            'tracking' => 'Shipment Tracking',
        ],
    ],
    'errors' => [
        'not-found' => 'Record not found.',
        'invalid-regionable' => 'The selected region does not exist.',
        'zone-not-resolved' => 'No shipping zone matches the destination address.',
        'vendor-not-authorized' => 'Record not found.',
    ],
    'enums' => [
        'method_type' => [
            'flat_rate' => 'Flat Rate',
            'weight_based' => 'Weight Based',
            'free' => 'Free',
            'pickup' => 'Pickup',
        ],
        'shipment_status' => [
            'pending' => 'Pending',
            'picked' => 'Picked',
            'packed' => 'Packed',
            'dispatched' => 'Dispatched',
            'in_transit' => 'In Transit',
            'delivered' => 'Delivered',
            'returned' => 'Returned',
        ],
    ],
];
