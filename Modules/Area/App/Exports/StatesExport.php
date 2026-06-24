<?php

declare(strict_types=1);

namespace Modules\Area\App\Exports;

use Illuminate\Database\Eloquent\Builder;
use Modules\Area\App\Repositories\StateRepository;
use Modules\BaseModule\App\Exports\BaseExportFile;

class StatesExport extends BaseExportFile
{
    public function query(): Builder
    {
        return app(StateRepository::class)->queryForExport($this->filters);
    }

    public function headings(): array
    {
        return [
            'ID',
            'English Name',
            'Arabic Name',
            'Code',
            'Country ID',
            'Country English Name',
            'Country Arabic Name',
            'Status',
            'Created At',
            'Updated At',
        ];
    }

    public function map($state): array
    {
        return [
            $state->id,
            $state->translate('en')?->name ?? 'N/A',
            $state->translate('ar')?->name ?? 'N/A',
            $state->code ?? 'N/A',
            $state->country_id ?? 'N/A',
            $state->country?->translate('en')?->name ?? 'N/A',
            $state->country?->translate('ar')?->name ?? 'N/A',
            $state->is_active ? 'Active' : 'Inactive',
            $this->formatDateTime($state->created_at),
            $this->formatDateTime($state->updated_at),
        ];
    }
}
