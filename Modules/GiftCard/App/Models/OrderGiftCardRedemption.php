<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\GiftCard\App\Filters\OrderGiftCardRedemptionFilter;

class OrderGiftCardRedemption extends Model
{
    use Filterable,
        HasFactory;

    protected $table = 'order_gift_card_redemptions';

    protected $fillable = [
        'order_id',
        'gift_card_id',
        'amount_used',
    ];

    protected $casts = [
        'amount_used' => 'decimal:2',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(OrderGiftCardRedemptionFilter::class);
    }

    public function giftCard(): BelongsTo
    {
        return $this->belongsTo(GiftCard::class, 'gift_card_id');
    }
}
