<?php

declare(strict_types=1);

namespace Modules\Product\App\resources\Tenant\Product;

use Illuminate\Http\Resources\Json\JsonResource;

class ProductVariantResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'product_id' => $this->product_id,
            'tenant_id' => $this->tenant_id,
            'sku' => $this->sku,
            // Translatable name (Astrotomic locale fallback applied automatically).
            'name' => $this->name,
            'description' => $this->description,
            'translations' => $this->getTranslationsArray(),
            'price' => (float) $this->price,
            'compare_at_price' => $this->compare_at_price !== null ? (float) $this->compare_at_price : null,
            'cost_price' => $this->cost_price !== null ? (float) $this->cost_price : null,
            'weight' => $this->weight !== null ? (float) $this->weight : null,
            'image_id' => $this->image_id,
            'is_active' => (bool) $this->is_active,
            'sort_order' => $this->sort_order,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),

            'image' => $this->whenLoaded('image', fn () => $this->image ? [
                'id' => $this->image->id,
                'url' => $this->image->url,
                'image_variants' => $this->image->imageVariantUrls(),
            ] : null),
            'attribute_values' => $this->whenLoaded('attributeValues', fn () => $this->attributeValues->map(fn ($av) => [
                'id' => $av->id,
                'label' => $av->label,
                'value' => $av->value,
                'color_hex' => $av->color_hex,
                'attribute' => $this->when($av->relationLoaded('attribute'), fn () => [
                    'id' => $av->attribute?->id,
                    'name' => $av->attribute?->name,
                ]),
            ])),
        ];
    }
}
