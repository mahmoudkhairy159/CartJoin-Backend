<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Tenant\App\Models\Tenant;
use Modules\Wallet\App\Enums\WalletExportStatus;
use Modules\Wallet\App\Filters\WalletExportFilter;

/**
 * WalletExport — queued export lifecycle (T028).
 */
class WalletExport extends Model
{
    use BelongsToCurrentTenant;
    use Filterable;
    use HasFactory;
    use ImmutableTenantAssignment;

    protected $table = 'wallet_exports';

    protected $fillable = [
        'public_id',
        'tenant_id',
        'requester_type',
        'requester_id',
        'export_type',
        'filter_snapshot',
        'lease_token',
        'truncated',
        'cutoff_at',
        'reconciliation_run_public_id',
        'status',
        'storage_disk',
        'file_path',
        'checksum',
        'row_count',
        'failure_code',
        'requested_at',
        'started_at',
        'completed_at',
        'expires_at',
    ];

    protected $hidden = ['lease_token', 'storage_disk', 'file_path'];

    protected $casts = [
        'truncated' => 'boolean',
        'cutoff_at' => 'datetime',
        'filter_snapshot' => 'array',
        'status' => WalletExportStatus::class,
        'row_count' => 'integer',
        'requested_at' => 'datetime',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(WalletExportFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function requester(): MorphTo
    {
        return $this->morphTo();
    }
}
