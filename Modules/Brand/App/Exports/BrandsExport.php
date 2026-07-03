<?php

declare(strict_types=1);

namespace Modules\Brand\App\Exports;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Exports\BaseExportFile;
use Modules\Brand\App\Repositories\BrandRepository;

class BrandsExport extends BaseExportFile
{
    public function query(): Builder
    {
        return app(BrandRepository::class)
            ->getAll($this->filters, ['translations']);
    }

    public function headings(): array
    {
        return [
            'ID',
            'Tenant ID',
            'Website URL',
            'Image',
            'English Name',
            'Arabic Name',
            'English Slug',
            'Arabic Slug',
            'Sort Order',
            'Status',
            'Created At',
            'Updated At',
        ];
    }

    public function map($brand): array
    {
        return [
            $brand->id,
            $brand->tenant_id,
            $brand->website_url ?? 'N/A',
            $brand->image ?? 'N/A',
            $brand->translate('en')?->name ?? 'N/A',
            $brand->translate('ar')?->name ?? 'N/A',
            $brand->translate('en')?->slug ?? 'N/A',
            $brand->translate('ar')?->slug ?? 'N/A',
            $brand->sort_order,
            $brand->is_active ? 'Active' : 'Inactive',
            $this->formatDateTime($brand->created_at),
            $this->formatDateTime($brand->updated_at),
        ];
    }
}
