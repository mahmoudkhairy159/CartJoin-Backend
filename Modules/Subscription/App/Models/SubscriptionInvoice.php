<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Modules\Subscription\App\Enums\BillingInvoiceStatus;

final class SubscriptionInvoice extends Model
{
    use BelongsToCurrentTenant, ImmutableTenantAssignment;

    protected $fillable = ['tenant_id', 'subscription_id', 'plan_id', 'number', 'idempotency_key', 'request_snapshot', 'plan_snapshot', 'currency_code', 'subtotal', 'tax_total', 'total', 'status', 'is_test', 'period_starts_at', 'period_ends_at', 'due_at', 'paid_at', 'payment_reference', 'failure_code'];

    protected $casts = ['request_snapshot' => 'array', 'plan_snapshot' => 'array', 'subtotal' => 'decimal:2', 'tax_total' => 'decimal:2', 'total' => 'decimal:2', 'status' => BillingInvoiceStatus::class, 'is_test' => 'boolean', 'period_starts_at' => 'datetime', 'period_ends_at' => 'datetime', 'due_at' => 'datetime', 'paid_at' => 'datetime'];

    public function hostedSession(): HasOne
    {
        return $this->hasOne(SubscriptionPaymentSession::class, 'invoice_id')
            ->ofMany(['id' => 'max']);
    }

    protected static function booted(): void
    {
        self::updating(function (self $invoice): void {
            if ((int) $invoice->getRawOriginal('status') === 2 && $invoice->isDirty()) {
                throw new \DomainException('Paid billing invoices are immutable.');
            }
        });
        self::deleting(fn () => throw new \DomainException('Void unpaid invoices instead of deleting evidence.'));
    }
}
