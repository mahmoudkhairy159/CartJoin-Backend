<?php

declare(strict_types=1);

namespace Modules\Payment\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\App\Casts\IntegerEnumName;
use Modules\Payment\App\Enums\PaymentGatewayProviderCode;

final class CheckoutPaymentOperation extends Model
{
    use BelongsToCurrentTenant, ImmutableTenantAssignment;

    protected $fillable = [
        'tenant_id', 'invoice_id', 'reference', 'provider', 'apple_pay', 'amount',
        'payment_intent_id', 'blocked_at', 'notified_at',
    ];

    protected $casts = [
        'provider' => IntegerEnumName::class.':'.PaymentGatewayProviderCode::class,
        'amount' => 'decimal:2',
        'apple_pay' => 'boolean',
    ];

    public function method(): ?string
    {
        return $this->apple_pay ? 'paymob_apple_pay' : $this->provider;
    }

    public function pending(): bool
    {
        return $this->payment_intent_id === null && $this->blocked_at === null;
    }
}
