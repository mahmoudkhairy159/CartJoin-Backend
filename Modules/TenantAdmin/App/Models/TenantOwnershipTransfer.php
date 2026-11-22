<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;

final class TenantOwnershipTransfer extends Model
{
    use BelongsToCurrentTenant, ImmutableTenantAssignment;

    protected $fillable = ['tenant_id', 'requested_by_id', 'target_admin_id', 'reason', 'expires_at', 'accepted_at', 'cancelled_at'];

    protected $casts = ['requested_by_id' => 'integer', 'target_admin_id' => 'integer', 'expires_at' => 'immutable_datetime',
        'accepted_at' => 'immutable_datetime', 'cancelled_at' => 'immutable_datetime'];

    public function summary(): array
    {
        return ['id' => $this->id, 'requested_by_id' => $this->requested_by_id, 'target_admin_id' => $this->target_admin_id,
            'reason' => $this->reason, 'expires_at' => $this->expires_at->toIso8601String()];
    }
}
