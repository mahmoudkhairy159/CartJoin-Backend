<?php

declare(strict_types=1);

namespace Modules\Payment\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Collection;
use Modules\Core\App\Casts\IntegerEnumName;
use Modules\Currency\App\Models\Currency;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Enums\PaymentStatusCode;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\Payment\App\Filters\PaymentFilter;
use Modules\Refund\App\Models\Refund;
use Modules\Tenant\App\Models\Tenant;

class Payment extends Model
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasFactory;
    use ImmutableTenantAssignment;

    protected $table = 'payments';

    protected $fillable = [
        'tenant_id',
        'order_id',
        'invoice_id',
        'payment_intent_id',
        'provider',
        'provider_transaction_id',
        'amount',
        'currency_id',
        'status',
        'paid_at',
        'metadata',
        'refunded_amount',
        'refunded_at',
        'proof_path',
        'confirmed_by_id',
        'confirmed_by_type',
        // BE-3: expiry-inquiry attempt tracking (BE-1 cap pattern).
        'inquiry_attempts',
        'last_inquiry_at',
    ];

    protected $casts = [
        'provider' => PaymentGatewayProvider::class,
        'status' => IntegerEnumName::class.':'.PaymentStatusCode::class.','.PaymentStatus::class,
        'amount' => 'decimal:2',
        'refunded_amount' => 'decimal:2',
        'paid_at' => 'datetime',
        'refunded_at' => 'datetime',
        'metadata' => 'array',
        'inquiry_attempts' => 'integer',
        'last_inquiry_at' => 'datetime',
    ];

    /**
     * Proof is stored on private disk and must never appear as a resolvable
     * public URL in any Resource serialization.
     */
    protected $hidden = [
        'proof_path',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(PaymentFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * 079-multi-vendor-checkout: retained for any payment that still
     * targets a single order directly; checkout-originated payments leave
     * this null and use `invoice()` instead.
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * 079-multi-vendor-checkout: the umbrella invoice this payment charges
     * — the authoritative link for a checkout-originated payment, which may
     * cover N vendor-split orders in one gateway transaction.
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function paymentIntent(): BelongsTo
    {
        return $this->belongsTo(PaymentIntent::class);
    }

    public function confirmedBy(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Refunds raised against this payment.
     *
     * `refunds.payment_id` is a real (nullable) FK with its own index, and
     * `Refund::payment()` is its inverse — this is simply the missing
     * forward side. A refund is always raised against exactly one child
     * ORDER, so an invoice-level payment covering N vendor orders can carry
     * N partial refunds here.
     *
     * Refund uses BelongsToCurrentTenant, whose stancl TenantScope is inert
     * while `tenancy()->initialized` is false — which it always is on the
     * central platform-admin surface — so this relation is NOT silently
     * tenant-filtered when read through the admin guard.
     */
    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class, 'payment_id');
    }

    /**
     * 079-multi-vendor-checkout: every Order this payment settles.
     *
     * A legacy single-order payment yields exactly `[order]`; a
     * checkout-originated (invoice-level) payment yields every child order
     * of its umbrella invoice, read through a fresh query — never the
     * cached `invoice.orders` relation — so a queued listener restored via
     * SerializesModels observes current rows, not a stale snapshot. Every
     * payment-lifecycle listener/mirror MUST iterate this rather than
     * `$payment->order`, which is null for invoice payments.
     *
     * @return Collection<int, Order>
     */
    public function affectedOrders(): Collection
    {
        if ($this->order_id !== null) {
            $order = $this->order;

            return $order instanceof Order ? collect([$order]) : collect();
        }

        if ($this->invoice_id !== null) {
            $query = Order::query()
                ->where('tenant_id', (int) $this->tenant_id)
                ->where('invoice_id', (int) $this->invoice_id)
                ->orderBy('id');
            $allocations = $this->frozenOrderAllocations();
            if ($allocations !== null) {
                $query->whereIn('id', $allocations->pluck('order_id'));
            }

            return $query->get()->toBase();
        }

        return collect();
    }

    /**
     * Ids of `affectedOrders()` without hydrating models. A single-order
     * payment answers from its own column (no query), which keeps this
     * usable from a plain unit test / serializer context.
     *
     * @return list<int>
     */
    public function affectedOrderIds(): array
    {
        if ($this->order_id !== null) {
            return [(int) $this->order_id];
        }

        if ($this->invoice_id !== null) {
            $allocations = $this->frozenOrderAllocations();
            if ($allocations !== null) {
                return $allocations->pluck('order_id')->map(static fn ($id): int => (int) $id)->all();
            }

            return Order::query()
                ->where('invoice_id', (int) $this->invoice_id)
                ->where('tenant_id', (int) $this->tenant_id)
                ->orderBy('id')
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->all();
        }

        return [];
    }

    /** A null result means the payment predates the frozen allocation contract. */
    public function frozenOrderAllocations(): ?Collection
    {
        if (($this->metadata['has_order_allocations'] ?? false) !== true) {
            return null;
        }

        return PaymentIntentOrderAllocation::query()
            ->where('tenant_id', (int) $this->tenant_id)
            ->where('payment_intent_id', $this->payment_intent_id)
            ->where('currency_id', (int) $this->currency_id)
            ->orderBy('order_id')
            ->get();
    }
}
