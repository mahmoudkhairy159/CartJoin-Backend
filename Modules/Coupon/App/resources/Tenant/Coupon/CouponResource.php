<?php

declare(strict_types=1);

namespace Modules\Coupon\App\resources\Tenant\Coupon;

use Modules\Coupon\App\resources\BaseCouponResource;

class CouponResource extends BaseCouponResource
{
    public function toArray($request): array
    {
        return array_merge($this->baseFields(), $this->restrictionFields(), [
            'tenant_id' => $this->tenant_id,
            'coupon_batch_id' => $this->coupon_batch_id,
            'usage_limit_global' => $this->usage_limit_global,
            'usage_limit_per_user' => $this->usage_limit_per_user,
            'used_count' => $this->used_count,
            'is_active' => $this->is_active,
            'first_order_only' => $this->first_order_only,
            'redemptions_count' => $this->whenCounted('redemptions'),
            'created_at' => $this->created_at?->toISO8601String(),
            'updated_at' => $this->updated_at?->toISO8601String(),

            'translations' => $this->getTranslationsArray(),
        ]);
    }
}
