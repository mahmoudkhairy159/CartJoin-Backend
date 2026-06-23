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
use Modules\Tenant\App\Repositories\TenantBranchRepository;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class TenantBranchesExport implements FromQuery, ShouldAutoSize, WithChunkReading, WithHeadings, WithMapping, WithStyles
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
        $repository = app(TenantBranchRepository::class);

        return $repository->getAll($this->filters, ['tenant'])
            ->orderBy('id', 'desc');
    }

    /**
     * Define headings for the export.
     */
    public function headings(): array
    {
        return [
            'ID',
            'Tenant ID',
            'Tenant Name',
            'Tenant Email',
            'Tenant Phone',
            'Branch Name',
            'Branch Slug',
            'Branch Address',
            'Branch Latitude',
            'Branch Longitude',
            'Branch Phone',
            'Branch Email',
            'Created At',
            'Updated At',
        ];
    }

    /**
     * Map data for each row.
     */
    public function map($tenantBranch): array
    {
        return [
            $tenantBranch->id,
            $tenantBranch->tenant_id,
            $tenantBranch->name,
            $tenantBranch->tenant?->email ?? 'N/A',
            $tenantBranch->tenant?->phone ?? 'N/A',
            $tenantBranch->name,
            $tenantBranch->slug,
            $tenantBranch->address ?? 'N/A',
            $tenantBranch->latitude ?? 'N/A',
            $tenantBranch->longitude ?? 'N/A',
            $tenantBranch->phone ?? 'N/A',
            $tenantBranch->email ?? 'N/A',
            $this->formatDateTime($tenantBranch->created_at),
            $this->formatDateTime($tenantBranch->updated_at),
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

            // Set background color for header; needs to match the number of headings (A to L = 12 columns)
            'A1:L1' => [
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => 'E2E8F0'],
                ],
            ],
        ];
    }
}
