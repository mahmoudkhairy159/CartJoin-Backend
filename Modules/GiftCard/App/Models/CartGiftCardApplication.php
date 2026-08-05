<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class CartGiftCardApplication extends Model
{
    protected $fillable = ['tenant_id', 'cart_id', 'gift_card_id', 'currency_id', 'requested_amount'];

    protected $casts = ['requested_amount' => 'decimal:2'];

    public function giftCard(): BelongsTo
    {
        return $this->belongsTo(GiftCard::class);
    }
}
