<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Tenant\App\Models\Tenant;

class LoyaltyAuditEvent extends Model
{
    use BelongsToCurrentTenant;
    use HasFactory;
    use ImmutableTenantAssignment;

    public const UPDATED_AT = null; // append-only

    protected $table = 'loyalty_audit_events';

    protected $fillable = [
        'tenant_id', 'public_id', 'actor_guard', 'actor_type', 'actor_id',
        'action', 'target_type', 'target_public_id', 'correlation_id', 'reason',
        'before', 'after', 'ip_address', 'user_agent', 'occurred_at',
    ];

    protected $casts = [
        'before' => 'array',
        'after' => 'array',
        'occurred_at' => 'datetime',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function actor(): BelongsTo
    {
        return $this->morphTo();
    }
}
