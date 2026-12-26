<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Exports;

use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Modules\BaseModule\App\Exports\BaseExportFile;
use Modules\VendorAdmin\App\Contracts\VendorAdminRepositoryInterface;
use Modules\VendorAdmin\App\Services\VendorStaffExportService;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;

class VendorAdminsExport extends BaseExportFile implements WithCustomValueBinder
{
    /**
     * Query for the export.
     */
    public function query(): Builder
    {
        $repository = app(VendorAdminRepositoryInterface::class);

        return $repository->getAll($this->filters, ['vendor.translations', 'role'])
            ->orderBy('id', 'desc')->limit(VendorStaffExportService::MAX_ROWS);
    }

    public function bindValue(Cell $cell, $value): bool
    {
        return (new StringValueBinder)->bindValue($cell, $value);
    }

    /**
     * Define headings for the export.
     */
    public function headings(): array
    {
        return [
            'ID',
            'Vendor ID',
            'Role ID',
            'Name',
            'Email',
            'Phone',
            'Status',
            'Is Owner',
            'Vendor Name',
            'Created At',
        ];
    }

    /**
     * Map data for each row.
     */
    public function map($vendorAdmin): array
    {
        return [
            $vendorAdmin->id,
            $vendorAdmin->vendor_id,
            $vendorAdmin->assignedRole()?->id,
            $vendorAdmin->name,
            $vendorAdmin->email,
            $vendorAdmin->phone,
            $vendorAdmin->is_active ? 'Active' : 'Inactive',
            $vendorAdmin->is_owner ? 'Yes' : 'No',
            $vendorAdmin->vendor?->name ?? 'N/A',
            $this->formatDateTime($vendorAdmin->created_at),
        ];
    }
}
