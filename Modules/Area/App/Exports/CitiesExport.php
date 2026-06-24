<?php

declare(strict_types=1);

namespace Modules\Area\App\Exports;

use Illuminate\Database\Eloquent\Builder;
use Modules\Area\App\Repositories\CityRepository;
use Modules\BaseModule\App\Exports\BaseExportFile;

class CitiesExport extends BaseExportFile
{
    public function query(): Builder
    {
        return app(CityRepository::class)->queryForExport($this->filters);
    }

    public function headings(): array
    {
        return [
            'ID',
            'English Name',
            'Arabic Name',
            'Country ID',
            'Country English Name',
            'Country Arabic Name',
            'State ID',
            'State English Name',
            'State Arabic Name',
            'Longitude',
            'Latitude',
            'Is Active',
            'Created At',
            'Updated At',
        ];
    }

    public function map($city): array
    {
        return [
            $city->id,
            $city->translate('en')?->name ?? 'N/A',
            $city->translate('ar')?->name ?? 'N/A',
            $city->country_id ?? 'N/A',
            $city->country?->translate('en')?->name ?? 'N/A',
            $city->country?->translate('ar')?->name ?? 'N/A',
            $city->state_id ?? 'N/A',
            $city->state?->translate('en')?->name ?? 'N/A',
            $city->state?->translate('ar')?->name ?? 'N/A',
            $city->longitude ?? 'N/A',
            $city->latitude ?? 'N/A',
            $city->is_active ? 'Active' : 'Inactive',
            $this->formatDateTime($city->created_at),
            $this->formatDateTime($city->updated_at),
        ];
    }
}
