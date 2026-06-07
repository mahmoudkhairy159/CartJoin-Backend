<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Exports;

use App\Traits\FormatsExportDateTimeTrait;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Modules\Tenant\App\Enums\TenantTypeEnum;
use Modules\Tenant\App\Models\Tenant;
use Modules\Tenant\App\Repositories\TenantRepository;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class TenantsExport implements FromQuery, ShouldAutoSize, WithChunkReading, WithHeadings, WithMapping, WithStyles
{
    use Exportable, FormatsExportDateTimeTrait;

    public function __construct(
        protected array $filters = [],
        protected int $chunkSize = 1000
    ) {}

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
            $tenant->status ? 'Active' : 'Inactive',
            $tenant->email,
            $tenant->phone,
            $tenant->image_url,
            $tenant->users_count ?? 0,
            $this->formatDateTime($tenant->created_at),
            $this->formatDateTime($tenant->updated_at),
        ];
    }

    /**
     * Chunk size for reading data.
     */
    public function chunkSize(): int
    {
        return $this->chunkSize;
    }

    /**
     * Apply styles to the worksheet.
     */
    public function styles(Worksheet $sheet): array
    {
        return [
            // Style the first row as bold
            1 => ['font' => ['bold' => true]],

            // Set background color for header; needs to match the number of headings (A to N = 14 columns)
            'A1:N1' => [
                'fill' => [
                    'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                    'startColor' => ['rgb' => 'E2E8F0'],
                ],
            ],
        ];
    }
}
