<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\Exports;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Exports\BaseExportFile;
use Modules\SupportTicket\App\Repositories\SupportTicketRepository;

class SupportTicketReportExport extends BaseExportFile
{
    public function query(): Builder
    {
        return app(SupportTicketRepository::class)->queryForExport($this->filters);
    }

    public function headings(): array
    {
        return [
            'ID',
            'Tenant ID',
            'Subject',
            'Description',
            'Creator ID',
            'Creator Type',
            'Assigned ID',
            'Assigned Type',
            'Status',
            'Priority',
            'Response',
            'Reviewed By',
            'Reviewed At',
            'Created At',
            'Updated At',
        ];
    }

    public function map($row): array
    {
        return [
            $row->id,
            $row->tenant_id ?? 'N/A',
            $row->subject ?? 'N/A',
            $row->description ?? 'N/A',
            $row->creator_id ?? 'N/A',
            $row->creator_type ?? 'N/A',
            $row->assigned_id ?? 'N/A',
            $row->assigned_type ?? 'N/A',
            $row->status?->value ?? 'N/A',
            $row->priority?->value ?? 'N/A',
            $row->response ?? 'N/A',
            $row->reviewed_by ?? 'N/A',
            $this->formatDateTime($row->reviewed_at),
            $this->formatDateTime($row->created_at),
            $this->formatDateTime($row->updated_at),
        ];
    }
}
