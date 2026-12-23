<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Modules\Cart\App\Models\Cart;

final class CheckoutSession extends Model
{
    use BelongsToCurrentTenant;

    protected $fillable = ['tenant_id', 'user_id', 'public_id', 'cart_id', 'purchase_cycle', 'basket_version', 'expires_at'];

    protected $casts = ['basket_version' => 'integer', 'expires_at' => 'immutable_datetime', 'confirmed_at' => 'immutable_datetime'];

    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class, 'checkout_session_id', 'public_id');
    }

    public function status(?Cart $cart): string
    {
        if ($this->confirmed_at !== null) {
            return 'confirmed';
        }
        if ($cart === null || $cart->id !== $this->cart_id || $cart->purchase_cycle !== $this->purchase_cycle) {
            return 'superseded';
        }

        return $this->expires_at->isFuture() && ! $cart->isExpired() ? 'open' : 'expired';
    }
}
