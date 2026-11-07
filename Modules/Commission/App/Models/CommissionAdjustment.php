<?php

declare(strict_types=1);

namespace Modules\Commission\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Order\App\Models\Order;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Commission\App\Enums\CommissionAdjustmentType;
use Modules\Commission\App\Filters\CommissionAdjustmentFilter;
use Modules\Currency\App\Models\Currency;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Models\Vendor;

class CommissionAdjustment extends Model
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasFactory;
    use ImmutableTenantAssignment;

    public const UPDATED_AT = null;

    protected $table = 'commission_adjustments';

    protected $fillable = [
        'tenant_id',
        'vendor_id',
        'order_id',
        'order_item_id',
        'refund_id',
        'order_item_commission_id',
        'type',
        'currency_id',
        'amount',
        'reason',
        'actor_id',
        'actor_type',
        'metadata',
    ];

    protected $casts = [
        'type' => CommissionAdjustmentType::class,
        'amount' => 'decimal:2',
        'metadata' => 'array',
        'created_at' => 'datetime',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(CommissionAdjustmentFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function commission(): BelongsTo
    {
        return $this->belongsTo(OrderItemCommission::class, 'order_item_commission_id');
    }

    public function actor(): MorphTo
    {
        return $this->morphTo();
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
