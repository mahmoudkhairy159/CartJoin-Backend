<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Exports;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Exports\BaseExportFile;
use Modules\VendorAdmin\App\Repositories\VendorAdminRepository;

class VendorAdminsExport extends BaseExportFile
{
    /**
     * Query for the export.
     */
    public function query(): Builder
    {
        $repository = app(VendorAdminRepository::class);

        return $repository->getAll($this->filters, ['vendor', 'role'])
            ->orderBy('id', 'desc');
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
            $vendorAdmin->role_id,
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
