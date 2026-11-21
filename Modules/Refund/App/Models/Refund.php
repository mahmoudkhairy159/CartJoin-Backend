<?php

declare(strict_types=1);

namespace Modules\Refund\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Currency\App\Models\Currency;
use Modules\GiftCard\App\Models\GiftCardRefundAllocation;
use Modules\Invoice\App\Models\CreditNote;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Models\Payment;
use Modules\Refund\App\Enums\RefundDestination;
use Modules\Refund\App\Enums\RefundFundingRail;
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
        'shipping_amount',
        'wallet_ledger_public_id',
        'funding_rail',
        'dispatch_started_at',
        'dispatch_binding_fingerprint',
        'verified_non_execution_at',
        'retry_of_refund_id',
        'effects_requested_at',
        'effects_published_at',
        'effects_attempts',
        'effects_last_attempt_at',
        'currency_id',
        'reason',
        'failure_reason',
        'settlement_reference',
        'settlement_proof_path',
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
        'shipping_amount' => 'decimal:2',
        'funding_rail' => RefundFundingRail::class,
        'dispatch_started_at' => 'datetime',
        'verified_non_execution_at' => 'datetime',
        'effects_requested_at' => 'datetime',
        'effects_published_at' => 'datetime',
        'effects_last_attempt_at' => 'datetime',
        'status' => RefundStatus::class,
        'destination' => RefundDestination::class,
        'settled_at' => 'datetime',
        'withdrawn_at' => 'datetime',
    ];

    // The raw private-disk object path is internal storage detail — every
    // surface exposes the boolean `has_settlement_proof` instead.
    protected $hidden = ['dispatch_binding_fingerprint', 'settlement_proof_path'];

    public function scopeEffectiveLegs(Builder $query): Builder
    {
        return $query->whereNotExists(fn ($replacement) => $replacement
            ->selectRaw('1')
            ->from('refunds as replacement')
            ->whereColumn('replacement.tenant_id', 'refunds.tenant_id')
            ->whereColumn('replacement.order_id', 'refunds.order_id')
            ->whereColumn('replacement.retry_of_refund_id', 'refunds.id'));
    }

    /**
     * Refunds whose amount must be treated as held against payment/order
     * headroom (BE-4): the in-flight statuses plus any FAILED leg whose
     * non-execution has NOT been verified — a gateway "failed" report can
     * be a transient lie, and the money may still move until the provider
     * says otherwise. A FAILED leg with verified_non_execution_at (or with
     * a replacement leg, which requires the verification) no longer holds.
     */
    public function scopeHoldsHeadroom(Builder $query): Builder
    {
        return $query->where(fn (Builder $holding) => $holding
            ->whereIn('status', RefundStatus::headroomReservingValues())
            ->orWhere(fn (Builder $unverified) => $unverified
                ->where('status', RefundStatus::FAILED->value)
                ->whereNull('verified_non_execution_at')));
    }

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

    /**
     * The umbrella invoice this refund ultimately credits.
     *
     * There is deliberately no `refunds.invoice_id` column: since
     * 079-multi-vendor-checkout a refund is always raised against exactly one
     * child *order* (refunds are per-vendor, so a shared invoice-level payment
     * can be partially refunded per vendor), and `orders.invoice_id` already
     * identifies the umbrella invoice. Traversing through the order therefore
     * keeps a single source of truth instead of a denormalised copy that could
     * drift from it.
     *
     * `order_id` is non-nullable, so this relation always resolves — unlike a
     * hop through the nullable `payment_id`.
     */
    public function invoice(): HasOneThrough
    {
        return $this->hasOneThrough(
            Invoice::class,
            Order::class,
            'id',         // orders.id matches refunds.order_id
            'id',         // invoices.id matches orders.invoice_id
            'order_id',   // local key on refunds
            'invoice_id', // local key on orders
        );
    }

    public function giftCardAllocations(): HasMany
    {
        return $this->hasMany(GiftCardRefundAllocation::class);
    }

    public function giftCardDestinations(): array
    {
        if (! $this->relationLoaded('giftCardAllocations')) {
            return [];
        }

        return $this->giftCardAllocations->map(function (GiftCardRefundAllocation $allocation): ?array {
            $credit = $allocation->credit;
            $redemption = $allocation->redemption;
            $card = $credit?->giftCard;
            if ($card === null || $redemption === null || (int) $allocation->tenant_id !== (int) $this->tenant_id
                || (int) $credit->tenant_id !== (int) $this->tenant_id || (int) $card->tenant_id !== (int) $this->tenant_id
                || (int) $redemption->tenant_id !== (int) $this->tenant_id || (int) $redemption->order_id !== (int) $this->order_id) {
                return null;
            }

            return [
                'card_public_id' => $card->public_id,
                'masked_code' => $card->masked_code,
                'amount' => (string) $allocation->amount,
                'kind' => (int) $redemption->gift_card_id === (int) $card->id ? 'original_gift_card' : 'replacement_gift_card',
            ];
        })->filter()->values()->all();
    }

    public function command(): BelongsTo
    {
        return $this->belongsTo(RefundCommand::class, 'refund_command_id');
    }

    public function creditNote(): HasOne
    {
        return $this->hasOne(CreditNote::class);
    }

    public function predecessor(): BelongsTo
    {
        return $this->belongsTo(self::class, 'retry_of_refund_id');
    }

    public function replacement(): HasOne
    {
        return $this->hasOne(self::class, 'retry_of_refund_id');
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
