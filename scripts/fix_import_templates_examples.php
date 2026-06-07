<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Fixes row2 example data in import templates so it aligns with headers
 * and matches importer validation expectations (formats, required fields).
 *
 * Run:
 *   php scripts/fix_import_templates_examples.php
 */
final class TemplateFixer
{
    public function run(): void
    {
        $targets = [
            __DIR__.'/../public/import-templates/import-users.xlsx' => [
                'users' => fn (array $h) => $this->rowUsersAdmin($h),
            ],
            __DIR__.'/../public/import-templates/import-tenant-routes.xlsx' => [
                'tenant-routes' => fn (array $h) => $this->rowTenantRoutes($h),
            ],
            __DIR__.'/../public/import-templates/import-route-shifts.xlsx' => [
                'route-shifts' => fn (array $h) => $this->rowRouteShifts($h),
                'route-shift-stops' => fn (array $h) => $this->rowRouteShiftStops($h),
            ],
            // if exists, also fix standalone stops template
            __DIR__.'/../public/import-templates/import-route-shift-stops.xlsx' => [
                'route-shift-stops' => fn (array $h) => $this->rowRouteShiftStops($h),
            ],
            __DIR__.'/../public/import-templates/import-trips.xlsx' => [
                'trips' => fn (array $h) => $this->rowTrips($h),
                'trip-stops' => fn (array $h) => $this->rowTripStops($h),
            ],
            __DIR__.'/../public/import-templates/import-trip-stops.xlsx' => [
                'trip-stops' => fn (array $h) => $this->rowTripStops($h),
            ],
            __DIR__.'/../public/import-templates/import-special-trip-requests.xlsx' => [
                'special-trip-requests' => fn (array $h) => $this->rowTripRequestsAdmin($h, 'special'),
            ],
            __DIR__.'/../public/import-templates/import-dynamic-trip-requests.xlsx' => [
                'dynamic-trip-requests' => fn (array $h) => $this->rowTripRequestsAdmin($h, 'dynamic'),
            ],
            __DIR__.'/../public/import-templates/tenant/import-riders.xlsx' => [
                'Users Import' => fn (array $h) => $this->rowTenantRiders($h),
            ],
            __DIR__.'/../public/import-templates/tenant/import-tenant-admins.xlsx' => [
                'Tenant Admins Import' => fn (array $h) => $this->rowTenantAdmins($h),
            ],
            __DIR__.'/../public/import-templates/tenant/import-special-trip-requests.xlsx' => [
                'Special Trip Requests' => fn (array $h) => $this->rowTripRequestsTenant($h, 'special'),
            ],
            __DIR__.'/../public/import-templates/tenant/import-dynamic-trip-requests.xlsx' => [
                'Dynamic Trip Requests' => fn (array $h) => $this->rowTripRequestsTenant($h, 'dynamic'),
            ],
        ];

        foreach ($targets as $path => $sheetMap) {
            if (! file_exists($path)) {
                continue;
            }

            $ss = IOFactory::load($path);
            foreach ($sheetMap as $sheetName => $rowFactory) {
                $ws = $ss->getSheetByName($sheetName);
                if (! $ws) {
                    continue;
                }

                $this->ensureTenantContractIdHeader($path, $ws);
                $headers = $this->readHeaders($ws);
                if ($headers === []) {
                    continue;
                }

                $values = $rowFactory($headers);
                $this->writeRow2($ws, $headers, $values);
            }

            IOFactory::createWriter($ss, 'Xlsx')->save($path);
            echo "Fixed examples: {$path}\n";
        }
    }

    /** @return array<int, string> */
    private function readHeaders(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $ws): array
    {
        $highest = Coordinate::columnIndexFromString($ws->getHighestDataColumn(1));
        $headers = [];
        for ($c = 1; $c <= $highest; $c++) {
            $v = trim((string) $ws->getCell([$c, 1])->getValue());
            if ($v !== '') {
                $headers[] = $v;
            }
        }

        return $headers;
    }

    /**
     * @param  array<int, string>  $headers
     * @param  array<string, mixed>  $valuesByHeader
     */
    private function writeRow2(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $ws, array $headers, array $valuesByHeader): void
    {
        foreach ($headers as $idx => $h) {
            $col = Coordinate::stringFromColumnIndex($idx + 1);
            $ws->setCellValue("{$col}2", $valuesByHeader[$h] ?? null);
        }
    }

    private function ensureTenantContractIdHeader(string $path, \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $ws): void
    {
        $normalizedPath = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path);
        if (! str_contains($normalizedPath, 'public'.DIRECTORY_SEPARATOR.'import-templates'.DIRECTORY_SEPARATOR.'tenant'.DIRECTORY_SEPARATOR)) {
            return;
        }

        $base = basename($path);
        if (! in_array($base, ['import-riders.xlsx', 'import-special-trip-requests.xlsx', 'import-dynamic-trip-requests.xlsx'], true)) {
            return;
        }

        // Only add for the main import sheet(s).
        if ($base === 'import-riders.xlsx' && $ws->getTitle() !== 'Users Import') {
            return;
        }
        if ($base === 'import-special-trip-requests.xlsx' && ! in_array($ws->getTitle(), ['special-trip-requests', 'Special Trip Requests'], true)) {
            return;
        }
        if ($base === 'import-dynamic-trip-requests.xlsx' && ! in_array($ws->getTitle(), ['dynamic-trip-requests', 'Dynamic Trip Requests'], true)) {
            return;
        }

        $headers = $this->readHeaders($ws);
        if (in_array('tenant_contract_id', $headers, true)) {
            return;
        }

        // Prefer to insert right after phone in riders, otherwise insert at the end.
        $insertIndex = count($headers) + 1;
        if ($base === 'import-riders.xlsx') {
            $pos = array_search('phone', $headers, true);
            if ($pos !== false) {
                $insertIndex = $pos + 2;
            }
        }

        $ws->insertNewColumnBefore(Coordinate::stringFromColumnIndex($insertIndex), 1);

        $col = Coordinate::stringFromColumnIndex($insertIndex);
        $ws->setCellValue($col.'1', 'tenant_contract_id');
    }

    /** @param array<int,string> $h */
    private function rowUsersAdmin(array $h): array
    {
        return [
            'name' => 'Ali Hassan',
            'username' => 'ali.hassan',
            'email' => 'ali.hassan@tenant.sa',
            'phone' => '+966501234567',
            'tenant_id' => 1,
            'tenant_contract_id' => 1,
            'type' => 1,
            'address' => 'Al-Malaz, Riyadh',
            'address_latitude' => 24.7005,
            'address_longitude' => 46.7340,
            'status' => 1,
            'blocked' => 0,
            'allowed_to_send_special_trip_requests' => 1,
            'allowed_to_send_dynamic_trip_requests' => 1,
            'password' => 'Password1!',
            'preferable_language' => 'ar',
        ];
    }

    private function rowTenantRoutes(array $h): array
    {
        return [
            'code' => 'ROUTE-A1',
            'name_en' => 'Morning Route A',
            'name_ar' => 'مسار الصباح أ',
            'description_en' => 'Route A description',
            'description_ar' => 'وصف المسار أ',
            'tenant_id' => 1,
            'tenant_contract_id' => 1,
            'tenant_branch_id' => 1,
            'type' => 1,
            'status' => 1,
            'vehicle_model_id' => 1,
            'vehicle_year_from' => 2020,
            'vehicle_year_to' => 2025,
        ];
    }

    private function rowRouteShifts(array $h): array
    {
        return [
            'shift_code' => 'SHIFT-001',
            'tenant_id' => 1,
            'tenant_contract_id' => 1,
            'route_id' => 1,
            'name_en' => 'Morning Shuttle',
            'name_ar' => 'رحلة الصباح',
            'description_en' => 'Morning shift',
            'description_ar' => 'وردية الصباح',
            'direction' => 1,
            'status' => 1,
            'max_capacity' => 10,
            'schedule_type' => 2,
            'start_date' => '2026-04-01',
            'end_date' => '2026-12-31',
            'days_of_week' => '1,2,3,4,5',
            'start_time' => '07:00:00',
            'arrival_time' => '08:30:00',
            'work_start_time' => '08:00:00',
            'work_end_time' => '17:00:00',
            'driver_id' => 1,
            'vehicle_id' => 1,
        ];
    }

    private function rowRouteShiftStops(array $h): array
    {
        return [
            'shift_code' => 'SHIFT-001',
            'order' => 1,
            'latitude' => 24.6877,
            'longitude' => 46.6804,
            'arrival_time' => '07:00:00',
            'name_en' => 'Departure Terminal',
            'address_en' => 'Riyadh Terminal',
            'name_ar' => 'محطة الانطلاق',
            'address_ar' => 'محطة الرياض',
        ];
    }

    private function rowTrips(array $h): array
    {
        return [
            'trip_name' => 'TRIP-001',
            'tenant_id' => 1,
            'tenant_contract_id' => 1,
            'tenant_route_id' => 1,
            'route_shift_id' => 1,
            'tenant_branch_id' => 1,
            'type' => 1,
            'direction' => 1,
            'trip_date' => '2026-04-01',
            'scheduled_start_time' => '07:00:00',
            'scheduled_end_time' => '08:30:00',
            'driver_id' => 1,
            'vehicle_id' => 1,
            'max_capacity' => 20,
            'copy_passengers_from_shift' => 1,
            'notes' => 'Example trip import',
        ];
    }

    private function rowTripStops(array $h): array
    {
        return [
            'trip_name' => 'TRIP-001',
            'stop_order' => 1,
            'stop_latitude' => 24.6877,
            'stop_longitude' => 46.6804,
            'stop_scheduled_arrival_time' => '07:00:00',
            'stop_name_en' => 'Departure Point',
            'stop_address_en' => 'Riyadh Terminal',
        ];
    }

    private function rowTripRequestsAdmin(array $h, string $type): array
    {
        $time = $type === 'special' ? '09:00:00' : '08:00:00';

        return [
            'tenant_id' => 1,
            'tenant_contract_id' => 1,
            'user_id' => 101,
            'driver_id' => 1,
            'vehicle_id' => 1,
            'pickup_latitude' => 24.7136,
            'pickup_longitude' => 46.6753,
            'pickup_address' => 'Pickup address',
            'destination_latitude' => 24.8000,
            'destination_longitude' => 46.7800,
            'destination_address' => 'Destination address',
            'requested_trip_date' => '2026-04-10',
            'requested_start_time' => $time,
            'body_type' => 3,
            'charge_code' => 'CH-001',
            'fm_number' => 'FM-001',
            'notes' => 'Example request',
        ];
    }

    private function rowTenantRiders(array $h): array
    {
        return [
            'name' => 'Ahmed Ali',
            'username' => 'ahmed.ali',
            'email' => 'ahmed@example.com',
            'phone' => '+201011111111',
            'type' => 1,
            'address' => 'Cairo, Egypt',
            'address_latitude' => 30.0444,
            'address_longitude' => 31.2357,
            'status' => 1,
            'blocked' => 0,
            'allowed_to_send_special_trip_requests' => 1,
            'allowed_to_send_dynamic_trip_requests' => 1,
            'password' => 'Password1!',
            'preferable_language' => 'en',
        ];
    }

    private function rowTenantAdmins(array $h): array
    {
        return [
            'role_id' => 1,
            'name' => 'Ahmed Tenant Admin',
            'username' => 'ahmed.ta',
            'email' => 'ahmed.ta@example.com',
            'phone' => '+201011111111',
            'birth_date' => '1990-01-01',
            'status' => 1,
            'blocked' => 0,
            'password' => 'Password1!',
        ];
    }

    private function rowTripRequestsTenant(array $h, string $type): array
    {
        $time = $type === 'special' ? '09:00:00' : '08:00:00';

        return [
            'tenant_contract_id' => 1,
            'user_id' => 101,
            'pickup_latitude' => 24.7136,
            'pickup_longitude' => 46.6753,
            'pickup_address' => 'Pickup address',
            'destination_latitude' => 24.8000,
            'destination_longitude' => 46.7800,
            'destination_address' => 'Destination address',
            'requested_trip_date' => '2026-04-10',
            'requested_start_time' => $time,
            'body_type' => 3,
            'charge_code' => 'CH-001',
            'fm_number' => 'FM-001',
            'notes' => 'Example request',
        ];
    }
}

(new TemplateFixer)->run();
