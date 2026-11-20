<?php

declare(strict_types=1);

namespace Modules\Product\App\resources\Admin\Product;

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
            'image_url' => $this->image_url,
            'image_variants' => $this->imageVariantUrls(),
            'is_featured' => (bool) $this->is_featured,
            'weight_unit' => $this->weight_unit?->value,
            'published_at' => $this->published_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),

            // Cross-tenant moderation sees the tenant context of each row.
            'tenant' => $this->whenLoaded('tenant', fn () => $this->tenant ? [
                'id' => $this->tenant->id,
                'name' => $this->tenant->name,
                'code' => $this->tenant->code,
            ] : null),
            'vendor' => $this->whenLoaded('vendor', fn () => $this->vendor ? [
                'id' => $this->vendor->id,
                'name' => $this->vendor->name,
            ] : null),
            'brand' => $this->whenLoaded('brand', fn () => $this->brand ? [
                'id' => $this->brand->id,
                'name' => $this->brand->name,
            ] : null),

            // Gallery (primary first — the model already sorts by sort_order).
            'images' => $this->whenLoaded('images', fn () => $this->images->map(fn ($i) => [
                'id' => $i->id,
                'url' => $i->url,
                'image_variants' => $i->imageVariantUrls(),
                'alt_text' => $i->alt_text,
                'is_primary' => (bool) $i->is_primary,
                'sort_order' => $i->sort_order,
            ])),

            // Variants (SKU/price matrix) — read-only on the admin surface;
            // authoring lives on the tenant guard.
            'variants' => $this->whenLoaded('variants', fn () => $this->variants->map(fn ($v) => [
                'id' => $v->id,
                'sku' => $v->sku,
                'name' => $v->name,
                'price' => $v->price !== null ? (string) $v->price : null,
                'compare_at_price' => $v->compare_at_price !== null ? (string) $v->compare_at_price : null,
                'cost_price' => $v->cost_price !== null ? (string) $v->cost_price : null,
                'weight' => $v->weight !== null ? (string) $v->weight : null,
                'image_url' => $v->image?->url,
                'image_variants' => $v->image?->imageVariantUrls() ?? [],
                'is_active' => (bool) $v->is_active,
                'sort_order' => $v->sort_order,
            ])),

            // Complete category set (eager-loaded on index and show); `primary`
            // mirrors the pivot flag the service sets on the first synced id.
            'categories' => $this->whenLoaded('categories', fn () => $this->categories->map(fn ($category) => [
                'id' => $category->id,
                'name' => $category->name,
                'primary' => (bool) ($category->pivot->is_primary ?? false),
            ])->values()->all()),

            'translations' => $this->getTranslationsArray(),
            'name' => $this->name,
        ];
    }
}
