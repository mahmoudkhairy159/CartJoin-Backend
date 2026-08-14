<?php

declare(strict_types=1);

namespace Modules\Refund\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Currency\App\Models\Currency;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Models\Payment;
use Modules\Refund\App\Enums\RefundDestination;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Refund\App\Filters\RefundFilter;
use Modules\Tenant\App\Models\Tenant;

class Refund extends Model
{
    use BelongsToCurrentTenant;
    use Filterable;
    use HasFactory;
    use ImmutableTenantAssignment;

    protected $fillable = [
        'tenant_id',
        'payment_id',
        'order_id',
        'refund_command_id',
        'provider_refund_id',
        'amount',
        'currency_id',
        'reason',
        'failure_reason',
        'status',
        'destination',
        'settled_at',
        'settled_by_type',
        'settled_by_id',
        'initiated_by_type',
        'initiated_by_id',
        'withdrawn_at',
        'withdrawn_by_type',
        'withdrawn_by_id',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'status' => RefundStatus::class,
        'destination' => RefundDestination::class,
        'settled_at' => 'datetime',
        'withdrawn_at' => 'datetime',
    ];

    public function modelFilter(): ?string
    {
        return $this->provideFilter(RefundFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function command(): BelongsTo
    {
        return $this->belongsTo(RefundCommand::class, 'refund_command_id');
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(RefundItem::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(RefundEvent::class);
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(RefundStatusHistory::class);
    }

    public function initiatedBy(): MorphTo
    {
        return $this->morphTo();
    }

    public function settledBy(): MorphTo
    {
        return $this->morphTo();
    }

    public function withdrawnBy(): MorphTo
    {
        return $this->morphTo();
    }
}
