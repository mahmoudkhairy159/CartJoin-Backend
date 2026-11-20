<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Models\Order;
use Modules\OrderReturn\App\Enums\ReturnRefundMethod;
use Modules\OrderReturn\App\Enums\ReturnRefundProgress;
use Modules\OrderReturn\App\Enums\ReturnStatus;
use Modules\OrderReturn\App\Filters\ReturnRequestFilter;
use Modules\Refund\App\Models\Refund;
use Modules\Refund\App\Models\RefundCommand;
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
        'requested_refund_method',
        'refund_progress',
        'refund_requested_by_type',
        'refund_requested_by_id',
        'refund_attempts',
        'refund_next_attempt_at',
        'reconciled_refund_command_id',
        'reconciled_refund_id',
        'approved_by_id',
        'approved_by_type',
        'approved_at',
        'rejected_at',
        'rejection_reason',
        'exchange_order_id',
        'received_at',
        'restocked_at',
        'refunded_at',
        'expires_at',
        'cancelled_at',
        'expired_at',
    ];

    protected $casts = [
        'status' => ReturnStatus::class,
        'refund_method' => ReturnRefundMethod::class,
        'requested_refund_method' => ReturnRefundMethod::class,
        'refund_progress' => ReturnRefundProgress::class,
        'refund_attempts' => 'integer',
        'refund_next_attempt_at' => 'datetime',
        'approved_at' => 'datetime',
        'rejected_at' => 'datetime',
        'received_at' => 'datetime',
        'restocked_at' => 'datetime',
        'refunded_at' => 'datetime',
        'expires_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'expired_at' => 'datetime',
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

    /**
     * The exchange order this return produced, when `refund_method` was
     * EXCHANGE. Nullable for every other refund method.
     */
    public function exchangeOrder(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'exchange_order_id');
    }

    public function hasExchangeEligibility(): bool
    {
        return config('orderreturn.exchanges_enabled', false)
            && $this->status->canTransitionTo(ReturnStatus::EXCHANGED)
            && $this->requested_refund_method === null
            && $this->refund_method === null
            && $this->refund_progress === null
            && $this->exchange_order_id === null;
    }

    public function retainedReplacement(): ?Order
    {
        $replacement = $this->relationLoaded('exchangeOrder') ? $this->exchangeOrder : null;
        if ($replacement === null || (int) $replacement->tenant_id !== (int) $this->tenant_id
            || (int) $replacement->user_id !== (int) $this->user_id
            || (int) $replacement->replacement_for_return_id !== (int) $this->id) {
            return null;
        }

        return $replacement;
    }

    /**
     * The umbrella invoice this return ultimately credits.
     *
     * There is deliberately no `return_requests.invoice_id` column: a return
     * always belongs to exactly one order (`order_id` is NOT NULL) and
     * `orders.invoice_id` already identifies the umbrella invoice, so
     * traversing through the order keeps one source of truth instead of a
     * denormalised copy that could drift. Mirrors `Refund::invoice()`.
     *
     * Resolves to `null` when the order predates invoicing
     * (`orders.invoice_id` is nullable).
     */
    public function invoice(): HasOneThrough
    {
        return $this->hasOneThrough(
            Invoice::class,
            Order::class,
            'id',         // orders.id matches return_requests.order_id
            'id',         // invoices.id matches orders.invoice_id
            'order_id',   // local key on return_requests
            'invoice_id', // local key on orders
        );
    }

    /**
     * The refunds this return produced.
     *
     * There is no FK either way: `ReturnService::issueRefund()` stamps the
     * originating return onto the refund *command*
     * (`refund_commands.source_type = 'return'`, `source_id = <return id>`),
     * and every `Refund` leg raised by that command carries its
     * `refund_command_id`. Expressed as a real `HasManyThrough` (rather than a
     * `whereHas` closure) so the relation is eager-loadable — an N+1 on a
     * cross-tenant oversight list is not acceptable.
     */
    public function refunds(): HasManyThrough
    {
        return $this->hasManyThrough(
            Refund::class,
            RefundCommand::class,
            'source_id',         // refund_commands.source_id matches return_requests.id
            'refund_command_id', // refunds.refund_command_id matches refund_commands.id
            'id',                // local key on return_requests
            'id',                // local key on refund_commands
        )->where('refund_commands.source_type', 'return');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ReturnItem::class, 'return_request_id');
    }

    public function shipments(): HasMany
    {
        return $this->hasMany(ReturnShipment::class, 'return_request_id');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(ReturnReceipt::class)->orderBy('id');
    }

    public function hasOpenIntake(): bool
    {
        return $this->status === ReturnStatus::APPROVED;
    }

    public function hasFinalReceipt(): bool
    {
        return in_array($this->status, [
            ReturnStatus::RECEIVED, ReturnStatus::RESTOCKED, ReturnStatus::REFUNDED, ReturnStatus::EXCHANGED,
        ], true);
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(ReturnStatusHistory::class, 'return_request_id');
    }

    public function approvedBy(): MorphTo
    {
        return $this->morphTo(__FUNCTION__, 'approved_by_type', 'approved_by_id');
    }

    public function refundRequestedBy(): MorphTo
    {
        return $this->morphTo(__FUNCTION__, 'refund_requested_by_type', 'refund_requested_by_id');
    }
}
