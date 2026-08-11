<?php

declare(strict_types=1);

namespace Modules\User\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Enums\UserExportJobStatus;
use Modules\User\App\Enums\UserExportJobType;

/**
 * Queued export/import-preview job lifecycle for the User module (PERF-001).
 *
 * Tracks Excel export generation and import-preview parsing so both run on
 * the named `exports`/`imports` queues instead of inside the API request.
 * Not tenant-scoped via BelongsToCurrentTenant: platform-admin exports have
 * a null tenant_id, so the standard current-tenant global scope would hide
 * tenant-admin export rows created outside a tenant context.
 */
class UserExportJob extends Model
{
    protected $table = 'user_export_jobs';

    protected $fillable = [
        'public_id',
        'tenant_id',
        'type',
        'status',
        'requester_guard',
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
        'type' => UserExportJobType::class,
        'status' => UserExportJobStatus::class,
        'filters_snapshot' => 'array',
        'stats_snapshot' => 'array',
        'row_count' => 'integer',
        'requester_id' => 'integer',
        'requested_at' => 'datetime',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * True when the requesting actor (same guard + id) may view/download this job.
     */
    public function belongsToRequester(string $requesterGuard, ?int $requesterId): bool
    {
        return $this->requester_guard === $requesterGuard
            && (int) $this->requester_id === (int) $requesterId;
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }
}
