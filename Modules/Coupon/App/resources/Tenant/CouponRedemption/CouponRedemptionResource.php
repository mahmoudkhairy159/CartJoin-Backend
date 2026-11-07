<?php

declare(strict_types=1);

namespace Modules\Coupon\App\resources\Tenant\CouponRedemption;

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
            'order_number' => $this->whenLoaded('order', fn () => $this->order?->order_number),
            'user_name' => $this->whenLoaded('user', fn () => $this->user?->name),
            'discount_amount' => $this->discount_amount,
            'status' => $this->status,
            'status_label' => $status?->label(),
            'created_at' => $this->created_at?->toISO8601String(),
        ];
    }
}
