<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Exports;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Exports\BaseExportFile;
use Modules\TenantAdmin\App\Contracts\TenantAdminRepositoryInterface;
use Modules\TenantAdmin\App\Models\TenantAdminExportJob;

class TenantAdminsExport extends BaseExportFile
{
    public function __construct(private readonly TenantAdminExportJob $job)
    {
        parent::__construct();
    }

    public function query(): Builder
    {
        return app(TenantAdminRepositoryInterface::class)->rowsForExport($this->job);
    }

    /**
     * Define headings for the export.
     */
    public function headings(): array
    {
        return [
            'ID',
            'Tenant ID',
            'Role ID',
            'Name',
            'Username',
            'Email',
            'Phone',
            'Status',
            'Blocked',
            'Birth Date',
            'Tenant Name',
            'Role Name',
            'Created At',

        ];
    }

    /**
     * Map data for each row.
     */
    public function map($tenantAdmin): array
    {
        return [
            $tenantAdmin->id,
            $tenantAdmin->tenant_id,
            $tenantAdmin->assignedRole()?->id,
            $tenantAdmin->name,
            $tenantAdmin->username,
            $tenantAdmin->email,
            $tenantAdmin->phone,
            $tenantAdmin->is_active ? 'Active' : 'Inactive',
            $tenantAdmin->blocked ? 'Yes' : 'No',
            $this->formatDate($tenantAdmin->birth_date),
            $tenantAdmin->tenant?->name ?? 'N/A',
            $tenantAdmin->assignedRole()?->name ?? 'N/A',
            $this->formatDateTime($tenantAdmin->created_at),
        ];
    }
}
