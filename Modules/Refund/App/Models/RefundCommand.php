<?php

declare(strict_types=1);

namespace Modules\Refund\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Order\App\Models\Order;
use Modules\Tenant\App\Models\Tenant;

/**
 * One logical refund decision (BUG-004 idempotency, DATA-001 source
 * identity). Every Refund leg created by the same command shares this row.
 */
class RefundCommand extends Model
{
    use BelongsToCurrentTenant;
    use ImmutableTenantAssignment;

    protected $fillable = [
        'tenant_id',
        'order_id',
        'idempotency_key',
        'payload_fingerprint',
        'source_type',
        'source_id',
        'initiated_by_type',
        'initiated_by_id',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    public function initiatedBy(): MorphTo
    {
        return $this->morphTo();
    }
}
