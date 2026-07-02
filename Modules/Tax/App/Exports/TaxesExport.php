<?php

declare(strict_types=1);

namespace Modules\Tax\App\Exports;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Exports\BaseExportFile;
use Modules\Tax\App\Repositories\TaxRepository;

class TaxesExport extends BaseExportFile
{
    public function query(): Builder
    {
        return app(TaxRepository::class)
            ->getAll($this->filters, ['translations', 'country.translations']);
    }

    public function headings(): array
    {
        return [
            'ID',
            'Code',
            'English Name',
            'Arabic Name',
            'Rate',
            'Country English Name',
            'Country Arabic Name',
            'Status',
            'Created At',
            'Updated At',
        ];
    }

    public function map($tax): array
    {
        return [
            $tax->id,
            $tax->code,
            $tax->translate('en')?->name ?? 'N/A',
            $tax->translate('ar')?->name ?? 'N/A',
            $tax->rate,
            $tax->country?->translate('en')?->name ?? 'N/A',
            $tax->country?->translate('ar')?->name ?? 'N/A',
            $tax->is_active ? 'Active' : 'Inactive',
            $this->formatDateTime($tax->created_at),
            $this->formatDateTime($tax->updated_at),
        ];
    }
}
