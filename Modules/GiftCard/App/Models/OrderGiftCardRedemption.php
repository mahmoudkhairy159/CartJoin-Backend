<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\GiftCard\App\Filters\OrderGiftCardRedemptionFilter;

class OrderGiftCardRedemption extends Model
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasFactory;
    use ImmutableTenantAssignment;

    protected $table = 'order_gift_card_redemptions';

    protected $fillable = [
        'tenant_id', 'order_id', 'gift_card_id', 'currency_id',
        'gift_card_transaction_id', 'amount_used', 'restored_amount',
        'allocation_metadata',
    ];

    protected $casts = [
        'amount_used' => 'decimal:2',
        'restored_amount' => 'decimal:2',
        'allocation_metadata' => 'array',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(OrderGiftCardRedemptionFilter::class);
    }

    public function giftCard(): BelongsTo
    {
        return $this->belongsTo(GiftCard::class, 'gift_card_id');
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(GiftCardTransaction::class, 'gift_card_transaction_id');
    }
}
