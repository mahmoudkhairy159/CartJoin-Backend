<?php

declare(strict_types=1);

namespace Modules\Faqs\App\Exports;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Exports\BaseExportFile;
use Modules\Faqs\App\Repositories\FaqCategoryRepository;

class FaqCategoriesExport extends BaseExportFile
{
    public function query(): Builder
    {
        return app(FaqCategoryRepository::class)
            ->getAll($this->filters, ['translations']);
    }

    public function headings(): array
    {
        return [
            'ID',
            'Tenant ID',
            'English Name',
            'Arabic Name',
            'Slug',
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
            $category->translate('en')?->name ?? 'N/A',
            $category->translate('ar')?->name ?? 'N/A',
            $category->translate(app()->getLocale())?->slug ?? 'N/A',
            $category->sort_order,
            $category->is_active ? 'Active' : 'Inactive',
            $this->formatDateTime($category->created_at),
            $this->formatDateTime($category->updated_at),
        ];
    }
}
