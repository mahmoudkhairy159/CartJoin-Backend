<?php

declare(strict_types=1);

/**
 * Ensures each Admin API resource folder contains a GET list-dropdown request, and removes
 * the standalone "List dropdown (admin)" folder (requests belong next to existing CRUD).
 */
function makeListDropdownRequest(string $segment, string $suffix = 'list-dropdown', ?string $displayName = null): array
{
    $pathParts = ['v1', $segment, $suffix];
    $raw = '{{ADMIN_URL}}/'.implode('/', $pathParts);

    return [
        'name' => $displayName ?? 'get All [DropDown]',
        'request' => [
            'auth' => [
                'type' => 'bearer',
                'bearer' => [
                    ['key' => 'token', 'value' => '{{token}}', 'type' => 'string'],
                ],
            ],
            'method' => 'GET',
            'header' => [
                ['key' => 'Accept', 'value' => 'application/json', 'type' => 'text'],
            ],
            'url' => [
                'raw' => $raw,
                'host' => ['{{ADMIN_URL}}'],
                'path' => $pathParts,
                'query' => [
                    ['key' => 'per_page', 'value' => '20', 'disabled' => true],
                ],
            ],
        ],
        'response' => [],
    ];
}

function folderHasSegmentListDropdown(array $items, string $segment): bool
{
    $needle = '/v1/'.$segment.'/list-dropdown';

    foreach ($items as $it) {
        $url = $it['request']['url'] ?? null;
        if (! is_array($url)) {
            continue;
        }
        $raw = $url['raw'] ?? '';
        if (is_string($raw) && str_contains($raw, $needle)) {
            return true;
        }
        $path = $url['path'] ?? [];
        if (is_array($path)
            && ($path[0] ?? '') === 'v1'
            && ($path[1] ?? '') === $segment
            && ($path[2] ?? '') === 'list-dropdown') {
            return true;
        }
    }

    return false;
}

function injectListDropdown(array &$items, string $segment, string $suffix = 'list-dropdown'): void
{
    if (folderHasSegmentListDropdown($items, $segment)) {
        return;
    }
    array_unshift($items, makeListDropdownRequest($segment, $suffix));
}

function dropdownPathKey(?array $request): ?string
{
    if ($request === null || ! isset($request['url']['path'])) {
        return null;
    }
    $path = $request['url']['path'];
    if (! is_array($path) || count($path) < 3) {
        return null;
    }
    $action = $path[2] ?? '';
    if ($action !== 'list-dropdown' && $action !== 'dropdown') {
        return null;
    }

    return implode('/', [$path[0], $path[1], $path[2]]);
}

function scoreDropdownRequest(array $item): int
{
    $score = 0;
    $name = $item['name'] ?? '';
    if ($name === 'get All [DropDown] (alias /dropdown)') {
        $score += 100;
    }
    if ($name === 'get All [DropDown]') {
        $score += 50;
    }
    if (str_contains($name, 'DropDown')) {
        $score += 10;
    }

    $bearer = $item['request']['auth']['bearer'][0]['value'] ?? '';
    if ($bearer === '{{token}}') {
        $score += 20;
    }

    $raw = $item['request']['url']['raw'] ?? '';
    if (is_string($raw) && ! str_contains($raw, '?')) {
        $score += 5;
    }

    $query = $item['request']['url']['query'] ?? [];
    if (is_array($query)) {
        foreach ($query as $q) {
            if (($q['disabled'] ?? false) === true) {
                $score += 2;
            }
        }
    }

    return $score;
}

/**
 * Keep a single canonical list-dropdown (or vehicles /dropdown alias) request per folder.
 */
function dedupeDropdownRequests(array &$items): void
{
    foreach ($items as &$child) {
        if (isset($child['item']) && is_array($child['item'])) {
            dedupeDropdownRequests($child['item']);
        }
    }
    unset($child);

    $winners = [];
    $toDrop = [];

    foreach ($items as $idx => $it) {
        if (isset($it['item']) || ! isset($it['request'])) {
            continue;
        }

        $key = dropdownPathKey($it['request']);
        if ($key === null) {
            continue;
        }

        if (! isset($winners[$key])) {
            $winners[$key] = $idx;

            continue;
        }

        $bestIdx = $winners[$key];
        if (scoreDropdownRequest($it) > scoreDropdownRequest($items[$bestIdx])) {
            $toDrop[] = $bestIdx;
            $winners[$key] = $idx;
        } else {
            $toDrop[] = $idx;
        }
    }

    foreach (array_unique($toDrop) as $idx) {
        unset($items[$idx]);
    }
}

/** @var array<string, string> parentName + "\0" + childName => URL segment */
$map = [
    "Area Management (Countries, States, Cities)\0Countries" => 'countries',
    "Area Management (Countries, States, Cities)\0States" => 'states',
    "Area Management (Countries, States, Cities)\0Cities" => 'cities',
    "Vehicles Management (Vehicles, Vehicle brands, Vehicle models, vehicle model types, special options)\0Vehicles" => 'vehicles',
    "Vehicles Management (Vehicles, Vehicle brands, Vehicle models, vehicle model types, special options)\0Vehicle Brands" => 'vehicle-brands',
    "Vehicles Management (Vehicles, Vehicle brands, Vehicle models, vehicle model types, special options)\0Vehicle Models" => 'vehicle-models',
    "Vehicles Management (Vehicles, Vehicle brands, Vehicle models, vehicle model types, special options)\0Vehicle Model Types" => 'vehicle-model-types',
    "Vehicles Management (Vehicles, Vehicle brands, Vehicle models, vehicle model types, special options)\0Vehicle Special Options" => 'special-options',
    "Core Management (config, Colors, Tags, Support Tickets, contact messages)\0tags" => 'tags',
    "Core Management (config, Colors, Tags, Support Tickets, contact messages)\0Colors" => 'colors',
    "Users and Drivers Management\0Users" => 'users',
    "Users and Drivers Management\0Drivers" => 'drivers',
    "Tenant Management (tenants, roles, permissions, admins, branches)\0Tenants" => 'tenants',
    "Tenant Management (tenants, roles, permissions, admins, branches)\0Tenant Contracts" => 'tenant-contracts',
    "Tenant Management (tenants, roles, permissions, admins, branches)\0Tenant-admins" => 'tenant-admins',
    "Tenant Management (tenants, roles, permissions, admins, branches)\0Tenant-branches" => 'tenant-branches',
    "Admin Management (Roles, Permissions, Admins)\0Roles" => 'roles',
    "Admin Management (Roles, Permissions, Admins)\0Admins" => 'admins',
    "Tenant Route Management (Tenant Routes, route shifts, route shift passenger, re-route requests)\0Tenant Routes" => 'tenant-routes',
    "Tenant Route Management (Tenant Routes, route shifts, route shift passenger, re-route requests)\0Route Shifts" => 'route-shifts',
    "Tenant Route Management (Tenant Routes, route shifts, route shift passenger, re-route requests)\0Route Shift Passengers" => 'route-shift-passengers',
    "Tenant Route Management (Tenant Routes, route shifts, route shift passenger, re-route requests)\0Re-Route Requests" => 'route-shift-reroute-requests',
    "Trip Management(trips, passengers, tracking, violations, feedbacks, trip requests )\0Trips" => 'trips',
    "Trip Management(trips, passengers, tracking, violations, feedbacks, trip requests )\0Trip Passengers" => 'trip-passengers',
    "Trip Management(trips, passengers, tracking, violations, feedbacks, trip requests )\0Trip Violations" => 'trip-violations',
    "Trip Management(trips, passengers, tracking, violations, feedbacks, trip requests )\0Trip Feedbacks" => 'trip-feedbacks',
    "Maintenance Management( Service centers, fuel brands, offices, car wash, gas stations, service routes, maintenance  Routes)\0Service Centers" => 'service-centers',
    "Maintenance Management( Service centers, fuel brands, offices, car wash, gas stations, service routes, maintenance  Routes)\0Fuel Brands" => 'fuel-brands',
    "Maintenance Management( Service centers, fuel brands, offices, car wash, gas stations, service routes, maintenance  Routes)\0Offices" => 'offices',
    "Maintenance Management( Service centers, fuel brands, offices, car wash, gas stations, service routes, maintenance  Routes)\0Car Wash" => 'car-washes',
    "Maintenance Management( Service centers, fuel brands, offices, car wash, gas stations, service routes, maintenance  Routes)\0Gas Stations" => 'gas-stations',
];

function walk(array &$folder, array $map): void
{
    $parentName = $folder['name'] ?? '';
    if (! isset($folder['item']) || ! is_array($folder['item'])) {
        return;
    }

    foreach ($folder['item'] as &$child) {
        if (! is_array($child) || ! isset($child['item']) || ! is_array($child['item'])) {
            continue;
        }

        $childName = $child['name'] ?? '';
        $key = $parentName."\0".$childName;
        if (isset($map[$key])) {
            injectListDropdown($child['item'], $map[$key]);
        }

        walk($child, $map);
    }
    unset($child);
}

$path = __DIR__.'/../Postman/Admin APIs.postman_collection.json';
$json = file_get_contents($path);
if ($json === false) {
    fwrite(STDERR, "Failed to read: {$path}\n");
    exit(1);
}

$collection = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

$v1Index = null;
foreach ($collection['item'] as $i => $top) {
    if (($top['name'] ?? '') === 'V1') {
        $v1Index = $i;
        break;
    }
}
if ($v1Index === null) {
    fwrite(STDERR, "V1 folder not found.\n");
    exit(1);
}

$collection['item'][$v1Index]['item'] = array_values(array_filter(
    $collection['item'][$v1Index]['item'],
    static fn ($child) => ($child['name'] ?? '') !== 'List dropdown (admin)'
));

walk($collection['item'][$v1Index], $map);

dedupeDropdownRequests($collection['item'][$v1Index]['item']);

$vehiclesManagementName = 'Vehicles Management (Vehicles, Vehicle brands, Vehicle models, vehicle model types, special options)';
foreach ($collection['item'][$v1Index]['item'] as &$section) {
    if (($section['name'] ?? '') !== $vehiclesManagementName) {
        continue;
    }
    foreach ($section['item'] as &$resourceFolder) {
        if (($resourceFolder['name'] ?? '') !== 'Vehicles' || ! isset($resourceFolder['item'])) {
            continue;
        }
        $hasLegacy = false;
        foreach ($resourceFolder['item'] as $it) {
            $raw = $it['request']['url']['raw'] ?? '';
            if (! is_string($raw)) {
                continue;
            }
            if (str_contains($raw, '{{ADMIN_URL}}/v1/vehicles/dropdown')) {
                $hasLegacy = true;
                break;
            }
        }
        if ($hasLegacy) {
            continue;
        }
        $insertAt = 0;
        foreach ($resourceFolder['item'] as $idx => $it) {
            $path = $it['request']['url']['path'] ?? [];
            if (is_array($path)
                && ($path[0] ?? '') === 'v1'
                && ($path[1] ?? '') === 'vehicles'
                && ($path[2] ?? '') === 'list-dropdown') {
                $insertAt = $idx + 1;
                break;
            }
        }
        $legacy = makeListDropdownRequest('vehicles', 'dropdown', 'get All [DropDown] (alias /dropdown)');
        array_splice($resourceFolder['item'], $insertAt, 0, [$legacy]);
    }
}
unset($section, $resourceFolder);

$normalizeDropdownTitles = static function (array &$node) use (&$normalizeDropdownTitles): void {
    if (isset($node['request'], $node['name']) && $node['name'] === 'list-dropdown') {
        $raw = $node['request']['url']['raw'] ?? '';
        if (is_string($raw) && str_contains($raw, '/list-dropdown')) {
            $node['name'] = 'get All [DropDown]';
        }
    }
    if (isset($node['item']) && is_array($node['item'])) {
        foreach ($node['item'] as &$child) {
            if (is_array($child)) {
                $normalizeDropdownTitles($child);
            }
        }
    }
};
$normalizeDropdownTitles($collection['item'][$v1Index]);

dedupeDropdownRequests($collection['item'][$v1Index]['item']);

file_put_contents(
    $path,
    json_encode($collection, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n"
);

$dropdownCount = 0;
$countDropdowns = static function (array $nodes) use (&$countDropdowns, &$dropdownCount): void {
    foreach ($nodes as $node) {
        if (isset($node['item'])) {
            $countDropdowns($node['item']);

            continue;
        }
        if (dropdownPathKey($node['request'] ?? null) !== null) {
            $dropdownCount++;
        }
    }
};
$countDropdowns($collection['item'][$v1Index]['item']);

echo "Synced list-dropdown into resource folders; removed standalone folder in {$path}\n";
echo "Canonical admin dropdown requests: {$dropdownCount}\n";
