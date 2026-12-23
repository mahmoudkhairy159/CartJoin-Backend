<?php

declare(strict_types=1);

namespace Modules\Cart\App\resources\User\Cart;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Loyalty\App\Enums\LoyaltyReservationStatus;
use Modules\Loyalty\App\Models\LoyaltyRedemptionReservation;
use Modules\Wallet\App\Enums\WalletHoldStatus;
use Modules\Wallet\App\Models\WalletHold;

class CartResource extends JsonResource
{
    public function toArray($request): array
    {
        $walletHold = $this->activeWalletHold();

        return [
            'id' => $this->id,
            'purchase_cycle' => $this->purchase_cycle,
            'basket_version' => $this->basket_version,
            'tenant_id' => $this->tenant_id,
            'user_id' => $this->user_id,
            'currency_id' => (int) $this->currency_id,
            'currency' => $this->whenLoaded('currency', fn () => $this->currency?->code, null),
            'expires_at' => $this->expires_at,
            'items_count' => $this->whenCounted('items', fn () => (int) $this->items_count, 0),
            'subtotal' => (string) $this->subtotal,
            'discount_total' => (string) $this->discount_total,
            'tax_total' => (string) $this->tax_total,
            'shipping_total' => (string) $this->shipping_total,
            'grand_total' => (string) $this->grand_total,
            'coupon_code' => $this->coupon_code,
            'coupon_discount' => (string) $this->coupon_discount,
            'coupon_shipping_discount' => '0.00',
            'coupon_reason_code' => $this->coupon_reason_code,
            'coupon_message' => $this->coupon_message,
            'coupon_pending_shipping' => (bool) $this->coupon_pending_shipping,
            'items' => CartItemResource::collection($this->whenLoaded('items')),
            ...($this->tender_projection ?? []),
            // Active cart-level holds so the storefront renders what is
            // actually applied instead of guessing.
            'wallet_applied' => (string) ($walletHold?->amount ?? '0.00'),
            'wallet_hold_public_id' => $walletHold?->public_id,
            'loyalty_redemption' => $this->loyaltyRedemption(),
        ];
    }

    private function activeWalletHold(): ?WalletHold
    {
        return WalletHold::query()->where('tenant_id', $this->tenant_id)
            ->where('cart_id', $this->id)->whereNull('order_id')
            ->where('status', WalletHoldStatus::ACTIVE)
            ->first(['public_id', 'amount']);
    }

    /** Active loyalty reservation on this cart, shaped for the storefront. */
    private function loyaltyRedemption(): ?array
    {
        $reservation = LoyaltyRedemptionReservation::query()
            ->where('tenant_id', $this->tenant_id)
            ->where('cart_id', $this->id)
            ->where('status', LoyaltyReservationStatus::ACTIVE)
            ->first(['requested_points', 'value_minor']);

        if (! $reservation) {
            return null;
        }

        return [
            'points' => (int) $reservation->requested_points,
            'value' => bcdiv((string) $reservation->value_minor, '100', 2),
        ];
    }
}
