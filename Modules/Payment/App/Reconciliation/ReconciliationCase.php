<?php

declare(strict_types=1);

namespace Modules\Payment\App\Reconciliation;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Core\App\Casts\IntegerEnumName;
use Modules\Currency\App\Models\Currency;
use Modules\Payment\App\Enums\PaymentGatewayProviderCode;

abstract class ReconciliationCase extends Model
{
    use BelongsToCurrentTenant, ImmutableTenantAssignment;

    protected $fillable = [
        'tenant_id', 'public_id', 'kind', 'subject_key', 'state', 'reason', 'revision', 'owner_id',
        'payment_id', 'payment_intent_id', 'payment_event_id', 'invoice_id', 'order_id', 'refund_id',
        'provider', 'amount', 'currency_id', 'opened_at', 'due_at', 'resolved_at', 'attempts',
        'lease_token', 'lease_until',
    ];

    protected $casts = [
        'kind' => IntegerEnumName::class.':'.ReconciliationKind::class,
        'state' => IntegerEnumName::class.':'.ReconciliationState::class,
        'provider' => IntegerEnumName::class.':'.PaymentGatewayProviderCode::class,
        'revision' => 'integer',
        'attempts' => 'integer',
        'amount' => 'decimal:2',
        'opened_at' => 'immutable_datetime',
        'due_at' => 'immutable_datetime',
        'resolved_at' => 'immutable_datetime',
        'lease_until' => 'immutable_datetime',
    ];

    abstract public function area(): string;

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }
}
