<?php

declare(strict_types=1);

namespace Modules\Payment\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;

final class PaymentIntentOrderAllocation extends Model
{
    use BelongsToCurrentTenant;
    use ImmutableTenantAssignment;

    protected $fillable = [
        'tenant_id',
        'payment_intent_id',
        'order_id',
        'currency_id',
        'external_amount',
        'wallet_amount',
        'gift_card_amount',
    ];

    protected $casts = [
        'external_amount' => 'decimal:2',
        'wallet_amount' => 'decimal:2',
        'gift_card_amount' => 'decimal:2',
    ];
}
