<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Exports;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Exports\BaseExportFile;
use Modules\Vendor\App\Repositories\VendorRepository;

class VendorsExport extends BaseExportFile
{
    /**
     * Query for the export.
     */
    public function query(): Builder
    {
        $repository = app(VendorRepository::class);

        return $repository->getAll($this->filters, ['translations'])
            ->orderBy('id', 'desc');
    }

    /**
     * Define headings for the export.
     */
    public function headings(): array
    {
        return [
            'ID',
            'Name',
            'Slug',
            'Email',
            'Phone',
            'Website',
            'Status',
            'Created At',
        ];
    }

    /**
     * Map data for each row.
     */
    public function map($vendor): array
    {
        return [
            $vendor->id,
            $vendor->name ?? 'N/A',
            $vendor->slug,
            $vendor->email,
            $vendor->phone ?? 'N/A',
            $vendor->website ?? 'N/A',
            $vendor->is_active ? 'Active' : 'Inactive',
            $this->formatDateTime($vendor->created_at),
        ];
    }
}
