<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\Exports;

use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Modules\BaseModule\App\Exports\BaseExportFile;
use Modules\SupportTicket\App\Repositories\SupportTicketRepository;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

class SupportTicketReportExport extends BaseExportFile implements WithCustomValueBinder
{
    public function bindValue(Cell $cell, $value): bool
    {
        if (is_string($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return (new DefaultValueBinder)->bindValue($cell, $value);
    }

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
