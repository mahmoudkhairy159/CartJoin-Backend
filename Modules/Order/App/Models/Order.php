<?php

declare(strict_types=1);

namespace Modules\Order\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use App\Scopes\ActiveScope;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Core\App\Casts\IntegerEnumName;
use Modules\Currency\App\Models\Currency;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Enums\PaymentStatus;
use Modules\Order\App\Enums\PaymentStatusCode;
use Modules\Order\App\Enums\ShippingStatus;
use Modules\Order\App\Enums\ShippingStatusCode;
use Modules\Order\App\Filters\OrderFilter;
use Modules\Payment\App\Models\Payment;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Modules\Vendor\App\Models\Vendor;

class Order extends Model
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasFactory;
    use ImmutableTenantAssignment;

    protected $table = 'orders';

    protected $fillable = [
        'is_guest_checkout',
        'pricing_snapshot_version',
        'tenant_id',
        'tenant_branch_id',
        'fulfillment_location_id',
        'subscription_order_period_start',
        'user_id',
        'vendor_id',
        'is_gift_card_purchase',
        'invoice_id',
        'order_number',
        'status',
        'currency_id',
        'subtotal',
        'discount_total',
        'coupon_id',
        'coupon_code',
        'coupon_discount',
        'coupon_shipping_discount',
        'tax_total',
        'shipping_total',
        'shipping_selection',
        'grand_total',
        'payable_total',
        'gift_card_total',
        'wallet_total',
        'loyalty_discount_total',
        'internal_tenders_committed_at',
        'external_payment_due',
        'payment_status',
        'shipping_status',
        'notes',
        'placed_at',
        'idempotency_key',
    ];

    protected $casts = [
        'tenant_branch_id' => 'integer',
        'fulfillment_location_id' => 'integer',
        'status' => IntegerEnumName::class.':'.OrderStatusCode::class.','.OrderStatus::class,
        'payment_status' => IntegerEnumName::class.':'.PaymentStatusCode::class.','.PaymentStatus::class,
        'shipping_status' => IntegerEnumName::class.':'.ShippingStatusCode::class.','.ShippingStatus::class,
        'subtotal' => 'decimal:2',
        'discount_total' => 'decimal:2',
        'coupon_discount' => 'decimal:2',
        'coupon_shipping_discount' => 'decimal:2',
        'tax_total' => 'decimal:2',
        'shipping_total' => 'decimal:2',
        'shipping_selection' => 'array',
        'grand_total' => 'decimal:2',
        'payable_total' => 'decimal:2',
        'gift_card_total' => 'decimal:2',
        'is_gift_card_purchase' => 'boolean',
        'wallet_total' => 'decimal:2',
        'loyalty_discount_total' => 'decimal:2',
        'internal_tenders_committed_at' => 'immutable_datetime',
        'external_payment_due' => 'decimal:2',
        'refunded_total' => 'decimal:2',
        'placed_at' => 'datetime',
        'settlement_requested_at' => 'immutable_datetime',
        'wallet_settlement_attempts' => 'integer',
        'gift_card_settlement_attempts' => 'integer',
        'gift_card_settlement_retry_at' => 'immutable_datetime',
        'gift_card_settlement_blocked_at' => 'immutable_datetime',
        'wallet_settlement_retry_at' => 'immutable_datetime',
        'wallet_settlement_blocked_at' => 'immutable_datetime',
        'paid_at' => 'datetime',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(OrderFilter::class);
    }

    public function shippingCharges(): array
    {
        $net = (string) ($this->shipping_total ?? '0.00');
        $discount = (string) ($this->coupon_shipping_discount ?? '0.00');

        return [
            'buyer_shipping_quote_total' => $this->isReplacement() ? null : ($this->shipping_selection['cost'] ?? null),
            'order_shipping_total' => $net,
            'order_shipping_before_discount' => bcadd($net, $discount, 2),
            'shipping_discount_total' => $discount,
        ];
    }

    public function isReplacement(): bool
    {
        return ($this->attributes['replacement_for_return_id'] ?? null) !== null;
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class)->withoutGlobalScope(ActiveScope::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The single vendor this order was sold by. Checkout creates one order
     * per vendor group, so `orders.vendor_id` is the source of truth for
     * order ownership; NULL means the tenant/platform owns every line.
     */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class, 'vendor_id');
    }

    /**
     * 079-multi-vendor-checkout: the umbrella invoice this (now always
     * single-vendor) order belongs to. Every order created via checkout has
     * exactly one parent invoice.
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class, 'order_id');
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(OrderAddress::class, 'order_id');
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class, 'order_id');
    }

    public function notes(): HasMany
    {
        return $this->hasMany(OrderNote::class, 'order_id');
    }

    /**
     * Cross-module money trail for the admin surfaces. Orders carries no
     * payments eager-load today; the platform-admin OrderResource embeds it
     * with `whenLoaded('payments')` so the detail response stays free of the
     * extra query on the list endpoint.
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'order_id');
    }
}
