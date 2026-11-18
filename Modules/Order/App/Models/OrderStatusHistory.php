<?php

declare(strict_types=1);

namespace Modules\Order\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Order\App\Filters\OrderStatusHistoryFilter;
use Modules\Tenant\App\Models\Tenant;

class OrderStatusHistory extends Model
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasFactory;
    use ImmutableTenantAssignment;

    public const UPDATED_AT = null;

    protected $table = 'order_status_history';

    protected $fillable = [
        'order_id',
        'tenant_id',
        'from_status',
        'to_status',
        'comment',
        'changed_by_id',
        'changed_by_type',
        'created_at',
        'fulfillment_receipt_id',
        'occurred_at',
        'is_test',
    ];

    protected $casts = [
        'created_at' => 'datetime',
        'occurred_at' => 'immutable_datetime',
        'is_test' => 'boolean',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(OrderStatusHistoryFilter::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function changedBy(): MorphTo
    {
        return $this->morphTo();
    }
}
