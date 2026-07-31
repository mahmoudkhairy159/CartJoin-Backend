<?php

declare(strict_types=1);

namespace Modules\ContactMessage\App\Exports;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Exports\BaseExportFile;
use Modules\ContactMessage\App\Repositories\ContactMessageRepository;

class ContactMessageReportExport extends BaseExportFile
{
    public function query(): Builder
    {
        return app(ContactMessageRepository::class)->queryForExport($this->filters);
    }

    public function headings(): array
    {
        return [
            'ID',
            'Tenant ID',
            'User ID',
            'Name',
            'Email',
            'Phone',
            'Subject',
            'Message',
            'Status',
            'Assigned To ID',
            'Updated By ID',
            'Updated By Type',
            'IP Address',
            'Feedback',
            'Created At',
            'Updated At',
        ];
    }

    public function map($row): array
    {
        return [
            $row->id,
            $row->tenant_id ?? 'N/A',
            $row->user_id ?? 'N/A',
            $row->name ?? 'N/A',
            $row->email ?? 'N/A',
            $row->phone ?? 'N/A',
            $row->subject ?? 'N/A',
            $row->message ?? 'N/A',
            $row->status?->value ?? 'N/A',
            $row->assigned_to_id ?? 'N/A',
            $row->updated_by_id ?? 'N/A',
            $row->updated_by_type ?? 'N/A',
            $row->ip_address ?? 'N/A',
            $row->feedback ?? 'N/A',
            $this->formatDateTime($row->created_at),
            $this->formatDateTime($row->updated_at),
        ];
    }
}
