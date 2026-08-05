<?php

declare(strict_types=1);

namespace Modules\Commission\App\Http\Resources\Tenant\Commission;

use Illuminate\Http\Resources\Json\JsonResource;

class BaseOrderItemCommissionResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'order_item_id' => $this->order_item_id,
            'vendor_id' => $this->vendor_id,
            'commission_amount' => (string) $this->commission_amount,
            'status' => $this->status?->value,
        ];
    }
}
