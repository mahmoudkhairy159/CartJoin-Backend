<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Exports;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Exports\BaseExportFile;
use Modules\Tenant\App\Enums\TenantTypeEnum;
use Modules\Tenant\App\Repositories\TenantRepository;

class TenantsExport extends BaseExportFile
{
    /**
     * Query for the export.
     */
    public function query(): Builder
    {
        $repository = app(TenantRepository::class);

        return $repository->filter($this->filters)
            ->withCount(['users'])
            ->orderBy('id', 'desc');
    }

    /**
     * Define headings for the export.
     */
    public function headings(): array
    {
        return [
            'ID',
            'Code',
            'Name',
            'Slug',
            'Type',
            'Status',
            'Email',
            'Phone',
            'Image URL',
            'Riders Count',
            'Created At',
            'Updated At',
        ];
    }

    /**
     * Map data for each row.
     */
    public function map($tenant): array
    {
        return [
            $tenant->id,
            $tenant->code,
            $tenant->name,
            $tenant->slug,
            $tenant->type ? TenantTypeEnum::from($tenant->type)->label() : 'N/A',
            $tenant->is_active ? 'Active' : 'Inactive',
            $tenant->email,
            $tenant->phone,
            $tenant->image_url,
            $tenant->users_count ?? 0,
            $this->formatDateTime($tenant->created_at),
            $this->formatDateTime($tenant->updated_at),
        ];
    }
}
