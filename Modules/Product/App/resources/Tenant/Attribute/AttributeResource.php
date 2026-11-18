<?php

declare(strict_types=1);

namespace Modules\Product\App\resources\Tenant\Attribute;

use Illuminate\Http\Resources\Json\JsonResource;

class AttributeResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'attribute_group_id' => $this->attribute_group_id,
            'name' => $this->name,
            'translations' => $this->getTranslationsArray(),
            'type' => $this->type?->value,
            'type_label' => $this->type?->label(),
            'is_filterable' => (bool) $this->is_filterable,
            'is_required' => (bool) $this->is_required,
            'sort_order' => $this->sort_order,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),

            'attribute_group' => $this->whenLoaded('attributeGroup', fn () => $this->attributeGroup ? [
                'id' => $this->attributeGroup->id,
                'name' => $this->attributeGroup->name,
            ] : null),
            'values' => $this->whenLoaded('values', fn () => $this->values->map(fn ($v) => [
                'id' => $v->id,
                'label' => $v->label,
                'value' => $v->value,
                'translations' => $v->getTranslationsArray(),
                'color_hex' => $v->color_hex,
                'sort_order' => $v->sort_order,
            ])),
        ];
    }
}
