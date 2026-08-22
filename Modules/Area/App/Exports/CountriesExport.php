<?php

declare(strict_types=1);

namespace Modules\Area\App\Exports;

use Illuminate\Database\Eloquent\Builder;
use Modules\Area\App\Repositories\CountryRepository;
use Modules\BaseModule\App\Exports\BaseExportFile;

class CountriesExport extends BaseExportFile
{
    public function query(): Builder
    {
        return app(CountryRepository::class)
            ->getAll($this->filters, ['translations', 'currency']);
    }

    public function headings(): array
    {
        return [
            'ID',
            'Code',
            'Phone Code',
            'Currency Code',
            'English Name',
            'Arabic Name',
            'Longitude',
            'Latitude',
            'Status',
            'Created At',
            'Updated At',
        ];
    }

    public function map($country): array
    {
        return [
            $country->id,
            $country->code,
            $country->phone_code ?? 'N/A',
            $country->currency?->code ?? 'N/A',
            $country->translate('en')?->name ?? 'N/A',
            $country->translate('ar')?->name ?? 'N/A',
            $country->longitude,
            $country->latitude,
            $country->is_active ? 'Active' : 'Inactive',
            $this->formatDateTime($country->created_at),
            $this->formatDateTime($country->updated_at),
        ];
    }
}
