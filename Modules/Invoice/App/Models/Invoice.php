<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use App\Scopes\ActiveScope;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Currency\App\Models\Currency;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Filters\InvoiceFilter;
use Modules\Order\App\Enums\PaymentStatusCode;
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
        'sequence_series',
        'sequence_period',
        'sequence_ordinal',
        'sequence_policy_version',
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
        'amount_paid',
        'amount_credited',
        'amount_due',
        'tax_rate',
        'billing_snapshot',
        'issuer_snapshot',
        'status',
        'issued_at',
        'due_at',
        'paid_at',
        'cancel_reason',
        'cancelled_by_type',
        'cancelled_by_id',
        'cancelled_at',
        'pdf_path',
    ];

    protected $casts = [
        'sequence_series' => 'integer',
        'sequence_ordinal' => 'integer',
        'sequence_policy_version' => 'integer',
        'subtotal' => 'decimal:2',
        'discount_total' => 'decimal:2',
        'tax_total' => 'decimal:2',
        'shipping_total' => 'decimal:2',
        'grand_total' => 'decimal:2',
        'amount_paid' => 'decimal:2',
        'amount_credited' => 'decimal:2',
        'amount_due' => 'decimal:2',
        'tax_rate' => 'decimal:2',
        'billing_snapshot' => 'array',
        'issuer_snapshot' => 'array',
        'status' => InvoiceStatus::class,
        'issued_at' => 'datetime',
        'due_at' => 'datetime',
        'paid_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    protected $hidden = ['guest_claim_phone_hash'];

    /**
     * True once the invoice carries a legal number — i.e. it has been
     * finalised (BE-2 item 1). A numberless invoice is a DRAFT: not yet a
     * legal document, never rendered as a PDF, ignored by the sequence
     * audit, cancellable without a credit note.
     */
    public function isFinalized(): bool
    {
        return $this->invoice_number !== null;
    }

    /**
     * The amount the buyer is still asked to pay, in the invoice currency:
     * header grand total minus everything already credited against it.
     * Tenders (wallet / gift card / loyalty) reduce this further at the
     * gateway (PaymentService::invoiceExternalPaymentDue()).
     */
    public function payableTotal(): string
    {
        return bccomp(bcsub((string) $this->grand_total, (string) $this->amount_credited, 2), '0', 2) < 0
            ? '0.00'
            : bcsub((string) $this->grand_total, (string) $this->amount_credited, 2);
    }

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
        return $this->belongsTo(Currency::class)->withoutGlobalScope(ActiveScope::class);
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

    public function scopeWithDocumentStatus(Builder $query): Builder
    {
        return $query->withExists(['payments as document_payment_captured' => fn (Builder $payment) => $payment
            ->whereColumn('payments.tenant_id', 'invoices.tenant_id')
            ->whereColumn('payments.currency_id', 'invoices.currency_id')
            ->whereIn('payments.status', [PaymentStatusCode::PAID->value, PaymentStatusCode::PARTIAL_REFUND->value, PaymentStatusCode::REFUNDED->value])]);
    }

    public function documentStatus(): ?InvoiceStatus
    {
        if ($this->status !== InvoiceStatus::ISSUED) {
            return $this->status;
        }

        if (! array_key_exists('document_payment_captured', $this->getAttributes())) {
            return null;
        }

        // Payment can commit before the queued listener records the invoice's Paid state.
        return $this->getAttribute('document_payment_captured') ? InvoiceStatus::PAID : InvoiceStatus::ISSUED;
    }
}
