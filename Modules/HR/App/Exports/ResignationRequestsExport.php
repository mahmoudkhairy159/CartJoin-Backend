<?php

declare(strict_types=1);

namespace Modules\HR\App\Exports;

use App\Traits\FormatsExportDateTimeTrait;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Modules\HR\App\Repositories\ResignationRequestRepository;

class ResignationRequestsExport implements FromQuery, WithHeadings, WithMapping, WithChunkReading, WithColumnWidths, WithStyles
{
    use FormatsExportDateTimeTrait;

    protected array $filters;
    protected int $chunkSize;
    protected ResignationRequestRepository $resignationRequestRepository;

    public function __construct(array $filters = [], int $chunkSize = 1000)
    {
        $this->filters = $filters;
        $this->chunkSize = $chunkSize;
        $this->resignationRequestRepository = app(ResignationRequestRepository::class);
    }

    public function query()
    {
        return $this->resignationRequestRepository
            ->getAll(
                $this->filters,
                ['driver', 'reviewedBy'],
                [],
                'created_at',
                'desc',
                []
            );
    }

    public function headings(): array
    {
        return [
            'ID',
            'Driver Name',
            'Driver Email',
            'Driver Phone',
            'Last Working Day',
            'Reason',
            'Resignation Type',
            'Status',
            'HR Comments',
            'Reviewed By',
            'Reviewed At',
            'Created At',
            'Updated At',
        ];
    }

    public function map($resignationRequest): array
    {
        return [
            $resignationRequest->id,
            $resignationRequest->driver?->name ?? 'N/A',
            $resignationRequest->driver?->email ?? 'N/A',
            $resignationRequest->driver?->phone ?? 'N/A',
            $this->formatDate($resignationRequest->last_working_day),
            $resignationRequest->reason,
            $resignationRequest->resignation_type?->label() ?? 'N/A',
            $resignationRequest->status?->label() ?? 'N/A',
            $resignationRequest->hr_comments ?? 'N/A',
            $resignationRequest->reviewedBy?->name ?? 'N/A',
            $this->formatDateTime($resignationRequest->reviewed_at),
            $this->formatDateTime($resignationRequest->created_at),
            $this->formatDateTime($resignationRequest->updated_at),
        ];
    }

    public function chunkSize(): int
    {
        return $this->chunkSize;
    }

    public function columnWidths(): array
    {
        return [
            'A' => 10,  // ID
            'B' => 25,  // Driver Name
            'C' => 30,  // Driver Email
            'D' => 20,  // Driver Phone
            'E' => 20,  // Last Working Day
            'F' => 50,  // Reason
            'G' => 20,  // Resignation Type
            'H' => 15,  // Status
            'I' => 50,  // HR Comments
            'J' => 25,  // Reviewed By
            'K' => 20,  // Reviewed At
            'L' => 20,  // Created At
            'M' => 20,  // Updated At
        ];
    }

    public function styles(Worksheet $sheet)
    {
        return [
            1 => ['font' => ['bold' => true]],
        ];
    }
}
