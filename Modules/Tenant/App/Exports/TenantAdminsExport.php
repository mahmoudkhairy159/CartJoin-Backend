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
use Modules\Tenant\App\Repositories\TenantAdminRepository;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class TenantAdminsExport implements FromQuery, ShouldAutoSize, WithChunkReading, WithHeadings, WithMapping, WithStyles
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
        $repository = app(TenantAdminRepository::class);

        return $repository->getAll($this->filters, ['tenant', 'role'])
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
            'Role ID',
            'Name',
            'Username',
            'Email',
            'Phone',
            'Status',
            'Blocked',
            'Birth Date',
            'Tenant Name',
            'Role Name',
            'Created At',

        ];
    }

    /**
     * Map data for each row.
     */
    public function map($tenantAdmin): array
    {
        return [
            $tenantAdmin->id,
            $tenantAdmin->tenant_id,
            $tenantAdmin->role_id,
            $tenantAdmin->name,
            $tenantAdmin->username,
            $tenantAdmin->email,
            $tenantAdmin->phone,
            $tenantAdmin->is_active ? 'Active' : 'Inactive',
            $tenantAdmin->blocked ? 'Yes' : 'No',
            $this->formatDate($tenantAdmin->birth_date),
            $tenantAdmin->tenant?->name ?? 'N/A',
            $tenantAdmin->role?->name ?? 'N/A',
            $this->formatDateTime($tenantAdmin->created_at),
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

            // Set background color for header; needs to match the number of headings (A to T = 20 columns)
            'A1:T1' => [
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => 'E2E8F0'],
                ],
            ],
        ];
    }
}
