<?php

declare(strict_types=1);

namespace Modules\AuditLog\App\Exports;

use Illuminate\Database\Eloquent\Builder;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\AuditLog\App\Support\AuditProperties;
use Modules\BaseModule\App\Exports\BaseExportFile;

class AuditLogsExport extends BaseExportFile
{
    public function query(): Builder
    {
        $filters = $this->filters;
        $ids = $filters['_snapshot_ids'] ?? [];
        unset($filters['_snapshot_ids']);

        return app(AuditLogServiceInterface::class)
            ->listForAdmin($filters)
            ->when($ids !== [], fn (Builder $query) => $query->whereIntegerInRaw('id', $ids))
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
            $log->properties ? json_encode(AuditProperties::forRead($log->properties), JSON_UNESCAPED_UNICODE) : 'N/A',
            $this->formatDateTime($log->created_at),
        ];
    }
}
