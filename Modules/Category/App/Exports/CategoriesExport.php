<?php

declare(strict_types=1);

namespace Modules\Category\App\Exports;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Exports\BaseExportFile;
use Modules\Category\App\Repositories\CategoryRepository;

class CategoriesExport extends BaseExportFile
{
    public function query(): Builder
    {
        return app(CategoryRepository::class)
            ->getAll($this->filters, ['translations']);
    }

    public function headings(): array
    {
        return [
            'ID',
            'Tenant ID',
            'Parent ID',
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

    public function map($category): array
    {
        return [
            $category->id,
            $category->tenant_id,
            $category->parent_id ?? 'N/A',
            $category->translate('en')?->name ?? 'N/A',
            $category->translate('ar')?->name ?? 'N/A',
            $category->translate('en')?->slug ?? 'N/A',
            $category->translate('ar')?->slug ?? 'N/A',
            $category->sort_order,
            $category->is_active ? 'Active' : 'Inactive',
            $this->formatDateTime($category->created_at),
            $this->formatDateTime($category->updated_at),
        ];
    }
}
