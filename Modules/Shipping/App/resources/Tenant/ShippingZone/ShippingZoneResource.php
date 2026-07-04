<?php

declare(strict_types=1);

namespace Modules\Shipping\App\resources\Tenant\ShippingZone;

use Illuminate\Http\Resources\Json\JsonResource;

class ShippingZoneResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'name' => $this->name,
            'is_active' => (bool) $this->is_active,
            'sort_order' => (int) $this->sort_order,
            'regions' => $this->whenLoaded('regions', fn () => $this->regions->map(fn ($r) => [
                'id' => $r->id,
                'regionable_type' => $r->regionable_type,
                'regionable_id' => $r->regionable_id,
                'regionable' => $this->when($r->relationLoaded('regionable') && $r->regionable, fn () => [
                    'id' => $r->regionable->id,
                    'name' => $r->regionable->name ?? $r->regionable->code ?? null,
                ]),
            ])),
            'methods_count' => $this->whenCounted('methods'),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
