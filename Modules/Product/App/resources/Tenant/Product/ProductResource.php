<?php

declare(strict_types=1);

namespace Modules\Product\App\resources\Tenant\Product;

use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'vendor_id' => $this->vendor_id,
            'brand_id' => $this->brand_id,
            'type' => $this->type?->value,
            'type_label' => $this->type?->label(),
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'sku' => $this->sku,
            'slug' => $this->slug,
            'image' => $this->image,
            'image_url' => $this->image_url,
            'image_variants' => $this->imageVariantUrls(),
            'sort_order' => $this->sort_order,
            'is_featured' => (bool) $this->is_featured,
            'weight' => $this->weight !== null ? (float) $this->weight : null,
            'weight_unit' => $this->weight_unit?->value,
            'width' => $this->width !== null ? (float) $this->width : null,
            'height' => $this->height !== null ? (float) $this->height : null,
            'depth' => $this->depth !== null ? (float) $this->depth : null,
            'dimension_unit' => $this->dimension_unit,
            'tax_class_id' => $this->tax_class_id,
            'published_at' => $this->published_at?->toIso8601String(),
            'is_publishable' => $this->whenLoaded('variants', fn () => $this->isPublishable()),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),

            // Translated attributes (Astrotomic fallback locale).
            'name' => $this->name,
            'description' => $this->description,
            'short_description' => $this->short_description,
            'meta_title' => $this->meta_title,
            'meta_description' => $this->meta_description,

            'translations' => $this->getTranslationsArray(),

            'brand' => $this->whenLoaded('brand', fn () => $this->brand ? [
                'id' => $this->brand->id,
                'name' => $this->brand->name,
            ] : null),
            'vendor' => $this->whenLoaded('vendor', fn () => $this->vendor ? [
                'id' => $this->vendor->id,
                'name' => $this->vendor->name,
                'tenant_vendor_id' => $this->vendor->relationLoaded('tenantVendors')
                    ? $this->vendor->tenantVendors->first()?->id
                    : null,
            ] : null),
            'categories' => $this->whenLoaded('categories', fn () => $this->categories->map(fn ($c) => [
                'id' => $c->id,
                'name' => $c->name,
                'pivot' => ['is_primary' => (bool) $c->pivot?->is_primary],
            ])),
            'images' => $this->whenLoaded('images', fn () => $this->images->map(fn ($i) => [
                'id' => $i->id,
                'url' => $i->url,
                'image_variants' => $i->imageVariantUrls(),
                'alt_text' => $i->alt_text,
                'is_primary' => (bool) $i->is_primary,
                'sort_order' => $i->sort_order,
            ])),
            'variants' => $this->whenLoaded('variants', fn () => $this->variants->map(fn ($v) => [
                'id' => $v->id,
                'sku' => $v->sku,
                'name' => $v->name,
                'price' => (float) $v->price,
                'compare_at_price' => $v->compare_at_price !== null ? (float) $v->compare_at_price : null,
                'is_active' => (bool) $v->is_active,
                'sort_order' => $v->sort_order,
            ])),
        ];
    }
}
