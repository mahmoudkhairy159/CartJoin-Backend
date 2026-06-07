<?php

declare(strict_types=1);

namespace Modules\HR\App\Exports;

use App\Traits\FormatsExportDateTimeTrait;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Modules\HR\App\Repositories\LeaveRequestRepository;

class LeaveRequestsExport implements FromQuery, WithChunkReading, WithHeadings, WithMapping
{
    use FormatsExportDateTimeTrait;

    protected array $filters;

    protected int $chunkSize;

    protected LeaveRequestRepository $leaveRequestRepository;

    public function __construct(array $filters = [], int $chunkSize = 1000)
    {
        $this->filters = $filters;
        $this->chunkSize = $chunkSize;
        $this->leaveRequestRepository = app(LeaveRequestRepository::class);
    }

    public function query()
    {
        return $this->leaveRequestRepository
            ->getAll(
                $this->filters,
                ['driver', 'approver'],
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
            'Type',
            'Request Type',
            'Half Day',
            'Start Date',
            'End Date',
            'Start Time',
            'End Time',
            'Total Days',
            'Reason',
            'Status',
            'Approved By',
            'Approved At',
            'Created At',
        ];
    }

    public function map($leaveRequest): array
    {
        return [
            $leaveRequest->id,
            $leaveRequest->driver->name ?? '',
            $leaveRequest->driver->email ?? '',
            $leaveRequest->driver->phone ?? '',
            $leaveRequest->type?->label() ?? '',
            $leaveRequest->request_type?->label() ?? '',
            $leaveRequest->is_half_day ? 'true' : 'false',
            $this->formatDate($leaveRequest->start_date),
            $this->formatDate($leaveRequest->end_date),
            $this->formatTime($leaveRequest->start_time),
            $this->formatTime($leaveRequest->end_time),
            $leaveRequest->total_days,
            $leaveRequest->reason,
            $leaveRequest->status?->label() ?? '',
            $leaveRequest->approver->name ?? '',
            $this->formatDateTime($leaveRequest->approved_at),
            $this->formatDateTime($leaveRequest->created_at),
        ];
    }

    public function chunkSize(): int
    {
        return $this->chunkSize;
    }
}
