<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Currency\App\Models\Currency;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Filters\InvoiceFilter;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Models\Payment;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;

class Invoice extends Model
{
    use BelongsToCurrentTenant;
    use Filterable;
    use HasFactory;
    use ImmutableTenantAssignment;

    protected $fillable = [
        'tenant_id',
        'invoice_number',
        'series',
        'invoiceable_type',
        'invoiceable_id',
        'user_id',
        'idempotency_key',
        'currency_id',
        'subtotal',
        'discount_total',
        'tax_total',
        'shipping_total',
        'grand_total',
        'tax_rate',
        'billing_snapshot',
        'issuer_snapshot',
        'status',
        'issued_at',
        'due_at',
        'paid_at',
        'pdf_path',
    ];

    protected $casts = [
        'subtotal' => 'decimal:2',
        'discount_total' => 'decimal:2',
        'tax_total' => 'decimal:2',
        'shipping_total' => 'decimal:2',
        'grand_total' => 'decimal:2',
        'tax_rate' => 'decimal:2',
        'billing_snapshot' => 'array',
        'issuer_snapshot' => 'array',
        'status' => InvoiceStatus::class,
        'issued_at' => 'datetime',
        'due_at' => 'datetime',
        'paid_at' => 'datetime',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(InvoiceFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function invoiceable(): MorphTo
    {
        return $this->morphTo();
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function creditNotes(): HasMany
    {
        return $this->hasMany(CreditNote::class);
    }

    /**
     * 079-multi-vendor-checkout: the umbrella invoice's per-vendor child
     * orders (1..N per checkout). This, not `invoiceable`, is the mechanism
     * linking an Invoice to the Orders it was issued for.
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * 079-multi-vendor-checkout: every payment attempt charged against this
     * umbrella invoice (`payments.invoice_id`). Checkout-originated
     * payments link here and leave `payments.order_id` null.
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
}
