<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Exports;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Exports\BaseExportFile;
use Modules\Tenant\App\Repositories\TenantBranchRepository;

class TenantBranchesExport extends BaseExportFile
{
    /**
     * Query for the export.
     */
    public function query(): Builder
    {
        $repository = app(TenantBranchRepository::class);

        return $repository->getAll($this->filters, ['tenant', 'address'])
            ->orderBy('id', 'desc');
    }

    /**
     * Define headings for the export.
     */
    public function headings(): array
    {
        return [
            'ID',
            'Tenant ID',
            'Tenant Name',
            'Tenant Email',
            'Tenant Phone',
            'Branch Name',
            'Branch Slug',
            'Branch Address',
            'Branch Latitude',
            'Branch Longitude',
            'Branch Phone',
            'Branch Email',
            'Created At',
            'Updated At',
        ];
    }

    /**
     * Map data for each row.
     */
    public function map($tenantBranch): array
    {
        return [
            $tenantBranch->id,
            $tenantBranch->tenant_id,
            $tenantBranch->name,
            $tenantBranch->tenant?->email ?? 'N/A',
            $tenantBranch->tenant?->phone ?? 'N/A',
            $tenantBranch->name,
            $tenantBranch->slug,
            $tenantBranch->address?->address ?? 'N/A',
            $tenantBranch->address?->latitude ?? 'N/A',
            $tenantBranch->address?->longitude ?? 'N/A',
            $tenantBranch->phone ?? 'N/A',
            $tenantBranch->email ?? 'N/A',
            $this->formatDateTime($tenantBranch->created_at),
            $this->formatDateTime($tenantBranch->updated_at),
        ];
    }
}
