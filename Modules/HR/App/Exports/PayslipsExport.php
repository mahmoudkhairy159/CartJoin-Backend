<?php

declare(strict_types=1);

namespace Modules\HR\App\Exports;

use App\Traits\FormatsExportDateTimeTrait;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Modules\HR\App\Repositories\PayslipRepository;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class PayslipsExport implements FromQuery, ShouldAutoSize, WithChunkReading, WithHeadings, WithMapping, WithStyles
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
        $repository = app(PayslipRepository::class);

        return $repository->filter($this->filters)
            ->with(['driver'])
            ->orderBy('pay_year', 'desc')
            ->orderBy('pay_month', 'desc')
            ->orderBy('created_at', 'desc');
    }

    /**
     * Define headings for the export.
     */
    public function headings(): array
    {
        return [
            'ID',
            'Driver ID',
            'Driver Name',
            'Driver Email',
            'Driver Phone',
            'Pay Year',
            'Pay Month',
            'Month Name',
            'Formatted Period',
            'Attachment URL',
            'Is Current Period',
            'Created By ID',
            'Created By Name',
            'Updated By ID',
            'Updated By Name',
            'Created At',
            'Updated At',
        ];
    }

    /**
     * Map data for each row.
     */
    public function map($payslip): array
    {
        return [
            $payslip->id,
            $payslip->driver_id,
            $payslip->driver?->name ?? 'N/A',
            $payslip->driver?->email ?? 'N/A',
            $payslip->driver?->phone ?? 'N/A',
            $payslip->pay_year,
            $payslip->pay_month,
            $payslip->month_name,
            $payslip->formatted_period,
            $payslip->attachment_url ?? 'N/A',
            $payslip->isCurrentPeriod() ? 'Yes' : 'No',
            $payslip->created_by_id ?? 'N/A',
            $payslip->created_by?->name ?? 'N/A',
            $payslip->updated_by_id ?? 'N/A',
            $payslip->updated_by?->name ?? 'N/A',
            $this->formatDateTime($payslip->created_at),
            $this->formatDateTime($payslip->updated_at),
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
                    'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                    'startColor' => ['rgb' => 'E2E8F0'],
                ],
            ],

            // Auto-fit column widths
            'A:T' => [
                'alignment' => [
                    'horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_LEFT,
                    'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_TOP,
                ],
            ],

            // Style for attachment URL column (make it clickable)
            'L:L' => [
                'font' => [
                    'color' => ['rgb' => '0066CC'],
                    'underline' => true,
                ],
            ],
        ];
    }
}
