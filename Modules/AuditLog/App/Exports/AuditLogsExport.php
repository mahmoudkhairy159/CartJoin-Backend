<?php

declare(strict_types=1);

namespace Modules\AuditLog\App\Exports;

use Illuminate\Database\Eloquent\Builder;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\BaseModule\App\Exports\BaseExportFile;

/**
 * Synchronous file export for the platform-admin audit trail (C4 pattern B:
 * `GET /export` streams the workbook). Replaces the former JSON-in-envelope
 * response, which was neither a download nor a job (AUDIT-OPEN-1).
 */
class AuditLogsExport extends BaseExportFile
{
    public function query(): Builder
    {
        return app(AuditLogServiceInterface::class)
            ->listForAdmin($this->filters)
            ->without(['subject', 'causer']);
    }

    public function headings(): array
    {
        return [
            'ID',
            'Tenant ID',
            'Log Name',
            'Event',
            'Description',
            'Subject Type',
            'Subject ID',
            'Causer Type',
            'Causer ID',
            'Batch UUID',
            'Properties',
            'Created At',
        ];
    }

    public function map($log): array
    {
        return [
            $log->id,
            $log->tenant_id ?? 'N/A',
            $log->log_name ?? 'N/A',
            $log->event ?? 'N/A',
            $log->description ?? 'N/A',
            $log->subject_type ?? 'N/A',
            $log->subject_id ?? 'N/A',
            $log->causer_type ?? 'N/A',
            $log->causer_id ?? 'N/A',
            $log->batch_uuid ?? 'N/A',
            $log->properties ? json_encode($log->properties, JSON_UNESCAPED_UNICODE) : 'N/A',
            $this->formatDateTime($log->created_at),
        ];
    }
}
