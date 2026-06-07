<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Normalizes Maatwebsite import $stats arrays into a stable API preview payload.
 *
 * Rollout checklist (add POST .../import/validate + *ImportPreview class per area):
 * - VehiclesImport, UsersImport, TenantsImport, TenantAdminsImport, AdminsImport, TenantRoutesImport
 * - Maintenance: ServiceCenters, GasStations, FuelBrands, Offices (CarWashes pilot done)
 * - Trip: workbook validate via {@see \Modules\Trip\App\Services\TripWorkbookImportOrchestrator} (custom `data` shape)
 * - TenantRoute: workbook validate via {@see \Modules\TenantRoute\App\Services\RouteShiftWorkbookImportOrchestrator} (custom `data` shape)
 */
final class ImportPreviewResponse
{
    /** @var list<string> */
    private const SENSITIVE_KEYS = ['password', 'password_confirmation'];

    /**
     * @param  array<string, mixed>  $stats
     * @return array{
     *     total_rows: int,
     *     skipped: int,
     *     skipped_empty: int,
     *     skipped_duplicated: int,
     *     would_create: int,
     *     would_update: int,
     *     failed: int,
     *     row_errors: list<array{row: int, errors: array<string, list<string>>, data?: array<string, mixed>}>
     * }
     */
    public static function fromImportStats(array $stats, bool $includeRowData = false): array
    {
        $rowErrors = [];
        foreach ($stats['errors'] ?? [] as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            $row = (int) ($entry['row'] ?? 0);
            $errors = is_array($entry['errors'] ?? null) ? $entry['errors'] : [];
            $item = [
                'row' => $row,
                'errors' => $errors,
            ];
            if ($includeRowData && isset($entry['data']) && is_array($entry['data'])) {
                $item['data'] = self::redactSensitiveImportRow($entry['data']);
            }
            $rowErrors[] = $item;
        }

        $skippedEmpty = (int) ($stats['skipped_empty'] ?? 0);
        $skippedDuplicated = (int) ($stats['skipped_duplicated'] ?? 0);
        $skippedTotal = (int) ($stats['skipped'] ?? ($skippedEmpty + $skippedDuplicated));

        return [
            'total_rows' => (int) ($stats['total'] ?? 0),
            'skipped' => $skippedTotal,
            'skipped_empty' => $skippedEmpty,
            'skipped_duplicated' => $skippedDuplicated,
            'would_create' => (int) ($stats['created'] ?? 0),
            'would_update' => (int) ($stats['updated'] ?? 0),
            'failed' => (int) ($stats['failed'] ?? 0),
            'row_errors' => $rowErrors,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function redactSensitiveImportRow(array $data): array
    {
        foreach (self::SENSITIVE_KEYS as $key) {
            if (array_key_exists($key, $data)) {
                $data[$key] = '[redacted]';
            }
        }

        return $data;
    }
}
