<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\GiftCard\App\Enums\GiftCardReservationStatus;

final class GiftCardReservation extends Model
{
    use BelongsToCurrentTenant;
    use HasFactory;
    use ImmutableTenantAssignment;

    protected $fillable = ['tenant_id', 'gift_card_id', 'currency_id', 'cart_id', 'order_id', 'reservation_operation_id', 'amount', 'status', 'idempotency_key', 'consumption_transaction_id', 'expires_at', 'consumed_at', 'released_at'];

    protected $casts = ['amount' => 'decimal:2', 'status' => GiftCardReservationStatus::class, 'expires_at' => 'datetime', 'consumed_at' => 'datetime', 'released_at' => 'datetime'];

    public function giftCard(): BelongsTo
    {
        return $this->belongsTo(GiftCard::class);
    }

    public function consumptionTransaction(): BelongsTo
    {
        return $this->belongsTo(GiftCardTransaction::class);
    }
}
