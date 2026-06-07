<?php

declare(strict_types=1);

/**
 * Patches Postman/Driver APIs.postman_collection.json with presigned-upload docs and requests.
 */
$path = __DIR__.'/../Postman/Driver APIs.postman_collection.json';

$collection = json_decode((string) file_get_contents($path), true);
if (! is_array($collection)) {
    fwrite(STDERR, "Invalid collection JSON\n");
    exit(1);
}

$presignedFolder = [
    'name' => 'Image Upload - Pre-Signed S3',
    'description' => "Driver maintenance, service/fuel routes, and emergency attachments.\n\nModels: MaintenanceRoute, ServiceRoute, Emergency.\nFlow: 1) POST presigned-upload 2) PUT upload_url to S3 3) POST route action with s3_key string.\nURL expires in 10 minutes.",
    'item' => [
        [
            'name' => '1. Generate Pre-Signed Upload URL',
            'event' => [
                [
                    'listen' => 'prerequest',
                    'script' => [
                        'exec' => [
                            "if (!pm.environment.get('upload_group_uuid')) {",
                            '    pm.environment.set(\'upload_group_uuid\', pm.variables.replaceIn(\'{{$randomUUID}}\'));',
                            '}',
                        ],
                        'type' => 'text/javascript',
                    ],
                ],
                [
                    'listen' => 'test',
                    'script' => [
                        'exec' => [
                            'if (pm.response.code === 200) {',
                            '    const response = pm.response.json();',
                            '    if (response.data && response.data.s3_key) {',
                            "        pm.environment.set('s3_key', response.data.s3_key);",
                            "        pm.environment.set('upload_url', response.data.upload_url);",
                            '    }',
                            '    if (response.data && response.data.files) {',
                            '        const first = response.data.files[0];',
                            "        if (first && first.s3_key) pm.environment.set('s3_key', first.s3_key);",
                            "        if (first && first.upload_url) pm.environment.set('upload_url', first.upload_url);",
                            '    }',
                            '}',
                        ],
                        'type' => 'text/javascript',
                    ],
                ],
            ],
            'request' => [
                'method' => 'POST',
                'header' => [
                    ['key' => 'Content-Type', 'value' => 'application/json'],
                    ['key' => 'Accept', 'value' => 'application/json'],
                    ['key' => 'Authorization', 'value' => 'Bearer {{driver_token}}', 'type' => 'text'],
                ],
                'body' => [
                    'mode' => 'raw',
                    'raw' => json_encode([
                        'upload_group_uuid' => '{{upload_group_uuid}}',
                        'model' => 'ServiceRoute',
                        'file_name' => 'odometer.jpg',
                        'file_type' => 'image/jpeg',
                    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
                    'options' => ['raw' => ['language' => 'json']],
                ],
                'url' => [
                    'raw' => '{{DRIVER_URL}}/v1/presigned-upload',
                    'host' => ['{{DRIVER_URL}}'],
                    'path' => ['v1', 'presigned-upload'],
                ],
                'description' => "model values for driver maintenance section:\n- MaintenanceRoute (maintenance-routes/*)\n- ServiceRoute (service-routes/*)\n- Emergency (emergencies/* — images + PDF/Office, max 2MB)",
            ],
            'response' => [],
        ],
        [
            'name' => '2. Upload File to S3 (Direct PUT)',
            'request' => [
                'method' => 'PUT',
                'header' => [
                    ['key' => 'Content-Type', 'value' => 'image/jpeg'],
                ],
                'body' => [
                    'mode' => 'file',
                    'file' => [],
                ],
                'url' => '{{upload_url}}',
                'description' => 'PUT binary file to upload_url from step 1. Content-Type must match file_type. No Bearer token on this request.',
            ],
            'response' => [],
        ],
    ],
];

$emergencyPresignedRequest = [
    'name' => 'store (presigned attachment)',
    'request' => [
        'auth' => [
            'type' => 'bearer',
            'bearer' => [['key' => 'token', 'value' => '{{token}}', 'type' => 'string']],
        ],
        'method' => 'POST',
        'header' => [
            ['key' => 'Authorization', 'value' => 'Bearer {{driver_token}}', 'type' => 'text'],
            ['key' => 'Accept', 'value' => 'application/json', 'type' => 'text'],
            ['key' => 'Content-Type', 'value' => 'application/json', 'type' => 'text'],
        ],
        'body' => [
            'mode' => 'raw',
            'raw' => json_encode([
                'trip_id' => 1,
                'latitude' => 24.7136,
                'longitude' => 46.6753,
                'address' => '250st , maadi',
                'type' => 1,
                'description' => 'Emergency with presigned attachment',
                'attachment' => 'temp/emergencies/{{upload_group_uuid}}/uuid-file.jpg',
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
            'options' => ['raw' => ['language' => 'json']],
        ],
        'url' => [
            'raw' => '{{DRIVER_URL}}/v1/emergencies',
            'host' => ['{{DRIVER_URL}}'],
            'path' => ['v1', 'emergencies'],
        ],
        'description' => 'Submit emergency with attachment as s3_key from presigned-upload (model: Emergency). Run steps 1-2 first.',
    ],
    'response' => [],
];

$patched = false;

$walk = function (array &$items) use (&$walk, $presignedFolder, $emergencyPresignedRequest, &$patched): void {
    foreach ($items as &$item) {
        if (($item['name'] ?? '') === 'Maintenance' && isset($item['item']) && is_array($item['item'])) {
            $hasPresigned = false;
            foreach ($item['item'] as $child) {
                if (($child['name'] ?? '') === 'Image Upload - Pre-Signed S3') {
                    $hasPresigned = true;
                    break;
                }
            }
            if (! $hasPresigned) {
                array_unshift($item['item'], $presignedFolder);
                $patched = true;
            }
        }

        if (($item['name'] ?? '') === 'Emergency' && isset($item['item']) && is_array($item['item'])) {
            $hasPresignedStore = false;
            foreach ($item['item'] as $child) {
                if (($child['name'] ?? '') === 'store (presigned attachment)') {
                    $hasPresignedStore = true;
                    break;
                }
            }
            if (! $hasPresignedStore) {
                foreach ($item['item'] as &$emergencyChild) {
                    if (($emergencyChild['name'] ?? '') === 'store' && isset($emergencyChild['request'])) {
                        $emergencyChild['request']['description'] = 'Multipart attachment (legacy). Prefer presigned flow: see store (presigned attachment).';
                    }
                }
                unset($emergencyChild);
                $item['item'][] = $emergencyPresignedRequest;
                $patched = true;
            }
        }

        if (isset($item['item']) && is_array($item['item'])) {
            $walk($item['item']);
        }
    }
};

if (isset($collection['item']) && is_array($collection['item'])) {
    $walk($collection['item']);
}

if (! $patched) {
    fwrite(STDOUT, "No changes applied (already patched or structure not found).\n");
    exit(0);
}

file_put_contents($path, json_encode($collection, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
fwrite(STDOUT, "Patched Driver APIs postman collection.\n");
