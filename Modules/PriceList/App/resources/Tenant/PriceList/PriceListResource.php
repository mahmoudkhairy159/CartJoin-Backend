<?php

declare(strict_types=1);

namespace Modules\PriceList\App\resources\Tenant\PriceList;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\PriceList\App\resources\Tenant\PriceListItem\PriceListItemResource;

class PriceListResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'user_group_id' => $this->user_group_id,
            'name' => $this->name,
            'currency_id' => $this->currency_id,
            'currency_code' => $this->whenLoaded('currency', fn () => $this->currency->code),
            'is_active' => (bool) $this->is_active,
            'valid_from' => $this->valid_from,
            'valid_to' => $this->valid_to,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'items' => PriceListItemResource::collection($this->whenLoaded('items')),
            'items_count' => $this->whenCounted('items'),
        ];
    }
}
