<?php

declare(strict_types=1);

namespace Modules\Reports\App\Support;

use Modules\Reports\App\Models\ReportExportFile;

final class ReportDefinitions
{
    public const PROFIT = 5;

    public const VENDOR_REVENUE = 2;

    public static function version(string $type, ?int $vendorId): ?int
    {
        return match (true) {
            $type === 'profit' => self::PROFIT,
            $type === 'revenue' && $vendorId !== null => self::VENDOR_REVENUE,
            default => null,
        };
    }

    public static function current(ReportExportFile $row): bool
    {
        $required = self::version($row->report_type, $row->vendor_id);

        return $required === null || (int) $row->definition_version === $required;
    }
}
