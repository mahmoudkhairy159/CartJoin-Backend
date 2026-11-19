<?php

declare(strict_types=1);

namespace Modules\Coupon\App\resources\Tenant\Coupon;

use Illuminate\Http\Resources\Json\JsonResource;

class CouponBatchResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => (int) $this->id,
            'name' => $this->name,
            'quantity' => $this->quantity,
            'created_at' => $this->created_at->toISO8601String(),
        ];
    }
}
