<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Order\App\Models\Order;
use Modules\OrderReturn\App\Enums\ReturnRefundMethod;
use Modules\OrderReturn\App\Enums\ReturnStatus;
use Modules\OrderReturn\App\Filters\ReturnRequestFilter;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;

class ReturnRequest extends Model
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasFactory;

    protected $table = 'return_requests';

    protected $fillable = [
        'tenant_id',
        'order_id',
        'user_id',
        'return_number',
        'status',
        'reason',
        'notes',
        'refund_method',
        'approved_by_id',
        'approved_by_type',
        'approved_at',
        'rejected_at',
        'rejection_reason',
        'exchange_order_id',
        'received_at',
        'restocked_at',
        'refunded_at',
    ];

    protected $casts = [
        'status' => ReturnStatus::class,
        'refund_method' => ReturnRefundMethod::class,
        'approved_at' => 'datetime',
        'rejected_at' => 'datetime',
        'received_at' => 'datetime',
        'restocked_at' => 'datetime',
        'refunded_at' => 'datetime',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(ReturnRequestFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * Soft reference to the order (no FK by design — the return must survive
     * order-side history edits, same convention as Shipment/Refund).
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ReturnItem::class, 'return_request_id');
    }

    public function shipments(): HasMany
    {
        return $this->hasMany(ReturnShipment::class, 'return_request_id');
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(ReturnStatusHistory::class, 'return_request_id');
    }

    public function approvedBy(): MorphTo
    {
        return $this->morphTo(__FUNCTION__, 'approved_by_type', 'approved_by_id');
    }
}
