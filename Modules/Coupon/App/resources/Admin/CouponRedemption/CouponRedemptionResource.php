<?php

declare(strict_types=1);

namespace Modules\Coupon\App\resources\Admin\CouponRedemption;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Coupon\App\Enums\CouponRedemptionStatus;

class CouponRedemptionResource extends JsonResource
{
    public function toArray($request): array
    {
        $status = CouponRedemptionStatus::tryFrom((string) $this->status);

        return [
            'id' => $this->id,
            'coupon_id' => $this->coupon_id,
            'tenant_id' => $this->tenant_id,
            'user_id' => $this->user_id,
            'order_id' => $this->order_id,
            'invoice_id' => $this->invoice_id,
            'currency_id' => $this->currency_id,
            'currency_code' => $this->whenLoaded('currency', fn () => $this->currency?->code),
            'coupon_code' => $this->coupon_code,
            'discount_amount' => $this->discount_amount,
            'shipping_discount_amount' => $this->shipping_discount_amount,
            'status' => $this->status,
            'status_label' => $status?->label(),
            'created_at' => $this->created_at?->toISO8601String(),
            'confirmed_at' => $this->confirmed_at?->toISO8601String(),
            'released_at' => $this->released_at?->toISO8601String(),

            // Eager-loaded by CouponService::getRedemptions(). Linked here
            // so the operator can see WHO redeemed and on WHICH order
            // without cross-referencing ids against other screens.
            'user' => $this->whenLoaded('user', fn () => $this->user ? [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'email' => $this->user->email,
            ] : null),
            'order' => $this->whenLoaded('order', fn () => $this->order ? [
                'id' => $this->order->id,
                'order_number' => $this->order->order_number,
                'status' => $this->order->status?->value,
                'grand_total' => $this->order->grand_total,
            ] : null),
        ];
    }
}
