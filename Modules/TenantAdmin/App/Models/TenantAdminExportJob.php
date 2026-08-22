<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\TenantAdmin\App\Enums\TenantAdminExportJobStatus;
use Modules\TenantAdmin\App\Enums\TenantAdminExportJobType;

class TenantAdminExportJob extends Model
{
    protected $table = 'tenant_admin_export_jobs';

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
        'type' => TenantAdminExportJobType::class,
        'status' => TenantAdminExportJobStatus::class,
        'filters_snapshot' => 'array',
        'stats_snapshot' => 'array',
        'row_count' => 'integer',
        'requester_id' => 'integer',
        'requested_at' => 'datetime',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    public function belongsToRequester(?int $requesterId): bool
    {
        return (int) $this->requester_id === (int) $requesterId;
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }
}
