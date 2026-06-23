<?php

declare(strict_types=1);

namespace Modules\Admin\App\Exports;

use App\Traits\FormatsExportDateTimeTrait;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Modules\Admin\App\Repositories\AdminRepository;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class AdminsExport implements FromQuery, ShouldAutoSize, WithChunkReading, WithHeadings, WithMapping, WithStyles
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
        $repository = app(AdminRepository::class);

        return $repository->filter($this->filters)
            ->with([
                'role',
            ])
            ->orderBy('id', 'desc');
    }

    /**
     * Define headings for the export.
     */
    public function headings(): array
    {
        return [
            'ID',
            'Name',
            'Username',
            'Email',
            'Phone',
            'Birth Date',
            'Role',
            'Is Active',
            'Blocked',
            'Created At',
        ];
    }

    /**
     * Map data for each row.
     */
    public function map($admin): array
    {
        return [
            $admin->id,
            $admin->name,
            $admin->username,
            $admin->email,
            $admin->phone ?? 'N/A',
            $this->formatDate($admin->birth_date),
            $admin->role?->name ?? 'N/A',
            $admin->is_active ? 'Active' : 'Inactive',
            $admin->blocked ? 'Yes' : 'No',
            $this->formatDateTime($admin->created_at),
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

            // Set background color for header; needs to match the number of headings
            'A1:S1' => [
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => 'E2E8F0'],
                ],
            ],
        ];
    }
}
