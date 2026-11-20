<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;

final class LoyaltyReconciliationRun extends Model
{
    use BelongsToCurrentTenant;
    use ImmutableTenantAssignment;

    public const QUEUED = 1;

    public const RUNNING = 2;

    public const COMPLETED = 3;

    public const FAILED = 4;

    protected $fillable = [
        'public_id', 'tenant_id', 'requested_by_type', 'requested_by_id',
        'status', 'mismatches', 'error_class', 'completed_at',
    ];

    protected $casts = ['completed_at' => 'datetime'];
}
