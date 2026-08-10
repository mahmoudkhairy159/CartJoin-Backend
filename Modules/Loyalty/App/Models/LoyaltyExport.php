<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Loyalty\App\Enums\LoyaltyExportStatus;
use Modules\Tenant\App\Models\Tenant;

class LoyaltyExport extends Model
{
    use BelongsToCurrentTenant;
    use HasFactory;
    use ImmutableTenantAssignment;

    protected $table = 'loyalty_exports';

    protected $fillable = [
        'tenant_id', 'public_id', 'requester_type', 'requester_id', 'report_type',
        'filters', 'status', 'storage_disk', 'storage_path', 'checksum', 'row_count',
        'requested_at', 'started_at', 'completed_at', 'expires_at', 'failure_code',
    ];

    protected $casts = [
        'status' => LoyaltyExportStatus::class,
        'filters' => 'array',
        'row_count' => 'integer',
        'requested_at' => 'datetime',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function requester(): BelongsTo
    {
        return $this->morphTo();
    }
}
