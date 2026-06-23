<?php

declare(strict_types=1);

namespace Modules\Area\App\Exports;

use App\Traits\FormatsExportDateTimeTrait;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Modules\Area\App\Repositories\StateRepository;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class StatesExport implements FromQuery, ShouldAutoSize, WithChunkReading, WithHeadings, WithMapping, WithStyles
{
    use Exportable, FormatsExportDateTimeTrait;

    public function __construct(
        protected array $filters = [],
        protected int $chunkSize = 1000
    ) {}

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

    public function chunkSize(): int
    {
        return $this->chunkSize;
    }

    public function styles(Worksheet $sheet): array
    {
        $lastColumn = Coordinate::stringFromColumnIndex(count($this->headings()));

        return [
            1 => ['font' => ['bold' => true]],
            "A1:{$lastColumn}1" => [
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => 'E2E8F0'],
                ],
            ],
        ];
    }
}
