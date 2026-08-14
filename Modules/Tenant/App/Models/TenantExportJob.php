<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Tenant\App\Enums\TenantExportJobStatus;
use Modules\Tenant\App\Enums\TenantExportJobType;

/**
 * Queued export/import-preview job lifecycle for the Tenant module (PERF-001).
 *
 * Tracks Excel export generation and import-preview parsing so both run on
 * the named `exports`/`imports` queues instead of inside the API request.
 */
class TenantExportJob extends Model
{
    protected $table = 'tenant_export_jobs';

    protected $fillable = [
        'public_id',
        'type',
        'status',
        'requester_id',
        'filters_snapshot',
        'storage_disk',
        'file_path',
        'row_count',
        'stats_snapshot',
        'failure_code',
        'error_message',
        'requested_at',
        'started_at',
        'completed_at',
        'expires_at',
    ];

    protected $casts = [
        'type' => TenantExportJobType::class,
        'status' => TenantExportJobStatus::class,
        'filters_snapshot' => 'array',
        'stats_snapshot' => 'array',
        'row_count' => 'integer',
        'requester_id' => 'integer',
        'requested_at' => 'datetime',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    /**
     * True when the requesting platform admin created this job.
     */
    public function belongsToRequester(?int $requesterId): bool
    {
        return (int) $this->requester_id === (int) $requesterId;
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }
}
