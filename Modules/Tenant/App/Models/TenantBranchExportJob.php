<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Models;

use Modules\BaseModule\App\Models\PlatformSpreadsheetJob;
use Modules\Tenant\App\Enums\TenantBranchExportJobStatus;
use Modules\Tenant\App\Enums\TenantBranchExportJobType;

/**
 * Queued export/import-preview job lifecycle for TenantBranch (PERF-001).
 *
 * Tracks Excel export generation and import-preview parsing so both run on
 * the named `exports`/`imports` queues instead of inside the API request.
 */
class TenantBranchExportJob extends PlatformSpreadsheetJob
{
    protected $table = 'tenant_branch_export_jobs';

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
        'type' => TenantBranchExportJobType::class,
        'status' => TenantBranchExportJobStatus::class,
        'filters_snapshot' => 'array',
        'stats_snapshot' => 'array',
        'row_count' => 'integer',
        'requester_id' => 'integer',
        'requested_at' => 'datetime',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
        'expires_at' => 'datetime',
    ];
}
