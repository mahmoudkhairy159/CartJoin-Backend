<?php

declare(strict_types=1);

namespace Modules\Product\App\resources\Tenant\AttributeGroup;

use Illuminate\Http\Resources\Json\JsonResource;

class AttributeGroupResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'name' => $this->name,
            'translations' => $this->getTranslationsArray(),
            'sort_order' => $this->sort_order,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),

            'attributes' => $this->whenLoaded('attributes', fn () => $this->attributes->map(fn ($a) => [
                'id' => $a->id,
                'name' => $a->name,
                'type' => $a->type?->value,
            ])),
        ];
    }
}
