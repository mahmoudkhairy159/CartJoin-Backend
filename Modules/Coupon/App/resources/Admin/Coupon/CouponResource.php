<?php

declare(strict_types=1);

namespace Modules\Coupon\App\resources\Admin\Coupon;

use Modules\Coupon\App\resources\BaseCouponResource;

class CouponResource extends BaseCouponResource
{
    public function toArray($request): array
    {
        return array_merge($this->baseFields(), $this->restrictionFields(), [
            'tenant_id' => $this->tenant_id,
            'coupon_batch_id' => $this->coupon_batch_id,
            'currency_id' => $this->currency_id,
            'currency' => $this->whenLoaded('currency', fn () => $this->currency ? [
                'id' => $this->currency->id,
                'code' => $this->currency->code,
                'symbol' => $this->currency->symbol,
            ] : null),
            'usage_limit_global' => $this->usage_limit_global,
            'usage_limit_per_user' => $this->usage_limit_per_user,
            'used_count' => $this->used_count,
            'is_active' => $this->is_active,
            'first_order_only' => $this->first_order_only,
            'redemptions_count' => $this->whenCounted('redemptions'),
            'created_at' => $this->created_at?->toISO8601String(),
            'updated_at' => $this->updated_at?->toISO8601String(),

            // Eager-loaded by indexWith()/showWith(); emitted here so the
            // admin list/detail no longer has to join tenant names
            // client-side from a cached lookup.
            'tenant' => $this->whenLoaded('tenant', fn () => [
                'id' => $this->tenant->id,
                'name' => $this->tenant->name,
                'code' => $this->tenant->code,
            ]),

            'translations' => $this->getTranslationsArray(),
        ]);
    }
}
