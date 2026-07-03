<?php

declare(strict_types=1);

namespace Modules\Product\App\Exports;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Exports\BaseExportFile;
use Modules\Product\App\Models\Product;

class ProductsExport extends BaseExportFile
{
    public function query(): Builder
    {
        return Product::query()
            ->with(['translations', 'brand', 'vendor'])
            ->filter($this->filters);
    }

    public function headings(): array
    {
        return [
            __('product::app.export.id'),
            __('product::app.export.tenant_id'),
            __('product::app.export.vendor_id'),
            __('product::app.export.brand_id'),
            __('product::app.export.type'),
            __('product::app.export.status'),
            __('product::app.export.sku'),
            __('product::app.export.slug'),
            __('product::app.export.name'),
            __('product::app.export.published_at'),
            __('product::app.export.created_at'),
        ];
    }

    public function map($row): array
    {
        return [
            $row->id,
            $row->tenant_id,
            $row->vendor_id,
            $row->brand_id,
            $row->type?->value,
            $row->status?->value,
            $row->sku,
            $row->slug,
            $row->name,
            $this->formatDateTime($row->published_at),
            $this->formatDateTime($row->created_at),
        ];
    }
}
