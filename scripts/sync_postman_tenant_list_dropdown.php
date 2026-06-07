<?php

declare(strict_types=1);

/**
 * Sync tenant list-dropdown requests in Postman/Tenant APIs.postman_collection.json.
 *
 * Targets:
 * - /v1/users/list-dropdown
 * - /v1/tenant-contracts/list-dropdown
 * - /v1/vehicles/list-dropdown
 * - /v1/tenant-roles/list-dropdown
 */
function makeTenantDropdownRequest(string $segment, array $query = []): array
{
    $path = ['v1', $segment, 'list-dropdown'];
    $requestQuery = [];

    foreach ($query as $key => $value) {
        $requestQuery[] = [
            'key' => $key,
            'value' => (string) $value,
            'disabled' => true,
        ];
    }

    return [
        'name' => 'get All [DropDown]',
        'request' => [
            'auth' => [
                'type' => 'bearer',
                'bearer' => [
                    ['key' => 'token', 'value' => '{{local-token}}', 'type' => 'string'],
                ],
            ],
            'method' => 'GET',
            'header' => [
                ['key' => 'Accept', 'value' => 'application/json', 'type' => 'text'],
            ],
            'url' => [
                'raw' => '{{TENANT_URL}}/'.implode('/', $path),
                'host' => ['{{TENANT_URL}}'],
                'path' => $path,
                'query' => $requestQuery,
            ],
        ],
        'response' => [],
    ];
}

function dropdownPathKey(?array $request): ?string
{
    if ($request === null) {
        return null;
    }

    $path = $request['url']['path'] ?? null;
    if (! is_array($path) || count($path) < 3) {
        return null;
    }

    if (($path[0] ?? '') !== 'v1' || ($path[2] ?? '') !== 'list-dropdown') {
        return null;
    }

    return implode('/', [$path[0], $path[1], $path[2]]);
}

function hasListDropdown(array $items, string $segment): bool
{
    $needle = 'v1/'.$segment.'/list-dropdown';

    foreach ($items as $item) {
        if (! is_array($item) || isset($item['item']) || ! isset($item['request'])) {
            continue;
        }

        $key = dropdownPathKey($item['request']);
        if ($key === $needle) {
            return true;
        }
    }

    return false;
}

function injectListDropdown(array &$items, string $segment, array $query = []): void
{
    if (hasListDropdown($items, $segment)) {
        return;
    }

    array_unshift($items, makeTenantDropdownRequest($segment, $query));
}

function dedupeListDropdown(array &$items): void
{
    $seen = [];
    $deduped = [];

    foreach ($items as $item) {
        if (is_array($item) && isset($item['item']) && is_array($item['item'])) {
            dedupeListDropdown($item['item']);
            $deduped[] = $item;

            continue;
        }

        $key = is_array($item) ? dropdownPathKey($item['request'] ?? null) : null;
        if ($key === null) {
            $deduped[] = $item;

            continue;
        }

        if (isset($seen[$key])) {
            continue;
        }

        $seen[$key] = true;
        $deduped[] = $item;
    }

    $items = array_values($deduped);
}

function walkAndInject(array &$node, array &$foundSegments): void
{
    if (! isset($node['item']) || ! is_array($node['item'])) {
        return;
    }

    $folderName = $node['name'] ?? '';

    if ($folderName === 'Users') {
        injectListDropdown($node['item'], 'users', ['per_page' => 20]);
        $foundSegments['users'] = true;
    }

    if ($folderName === 'Tenant Contracts') {
        injectListDropdown($node['item'], 'tenant-contracts', ['per_page' => 20]);
        $foundSegments['tenant-contracts'] = true;
    }

    if ($folderName === 'Vehicles') {
        injectListDropdown($node['item'], 'vehicles', [
            'contract_id' => 1,
            'type' => 1,
            'ignore_contract_vehicle_rules' => 0,
            'per_page' => 20,
        ]);
        $foundSegments['vehicles'] = true;
    }

    if ($folderName === 'Roles' || $folderName === 'Tenant Roles') {
        injectListDropdown($node['item'], 'tenant-roles', [
            'search' => 'supervisor',
            'per_page' => 20,
        ]);
        $foundSegments['tenant-roles'] = true;
    }

    foreach ($node['item'] as &$child) {
        if (is_array($child)) {
            walkAndInject($child, $foundSegments);
        }
    }
    unset($child);
}

$path = __DIR__.'/../Postman/Tenant APIs.postman_collection.json';
$json = file_get_contents($path);

if ($json === false) {
    fwrite(STDERR, "Failed to read {$path}\n");
    exit(1);
}

$collection = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

$v1Index = null;
foreach ($collection['item'] ?? [] as $idx => $node) {
    if (($node['name'] ?? '') === 'V1') {
        $v1Index = $idx;
        break;
    }
}

if ($v1Index === null) {
    fwrite(STDERR, "V1 folder not found in tenant collection.\n");
    exit(1);
}

$foundSegments = [
    'users' => false,
    'tenant-contracts' => false,
    'vehicles' => false,
    'tenant-roles' => false,
];

walkAndInject($collection['item'][$v1Index], $foundSegments);

if (! $foundSegments['vehicles']) {
    $collection['item'][$v1Index]['item'][] = [
        'name' => 'Vehicles',
        'item' => [
            makeTenantDropdownRequest('vehicles', [
                'contract_id' => 1,
                'type' => 1,
                'ignore_contract_vehicle_rules' => 0,
                'per_page' => 20,
            ]),
        ],
    ];
}

if (! $foundSegments['tenant-roles']) {
    $collection['item'][$v1Index]['item'][] = [
        'name' => 'Tenant Roles',
        'item' => [
            makeTenantDropdownRequest('tenant-roles', [
                'search' => 'supervisor',
                'per_page' => 20,
            ]),
        ],
    ];
}

dedupeListDropdown($collection['item'][$v1Index]['item']);

file_put_contents(
    $path,
    json_encode($collection, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n"
);

echo "Synced tenant list-dropdown requests in {$path}\n";
