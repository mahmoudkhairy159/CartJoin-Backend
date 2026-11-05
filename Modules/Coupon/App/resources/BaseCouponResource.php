<?php

declare(strict_types=1);

namespace Modules\Coupon\App\resources;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Coupon\App\Enums\CouponType;

/**
 * Shared base resource for Coupon across the Admin, Tenant and User
 * surfaces, mirroring BaseBrandResource / BaseCategoryResource.
 */
class BaseCouponResource extends JsonResource
{
    /**
     * Fields common to every Coupon surface.
     */
    protected function baseFields(): array
    {
        $type = CouponType::tryFrom((string) $this->type);

        return [
            'id' => $this->id,
            'code' => $this->code,
            'type' => $this->type,
            'type_label' => $type?->label(),
            'value' => $this->value,
            'min_order_amount' => $this->min_order_amount,
            'max_discount_amount' => $this->max_discount_amount,
            'is_stackable' => (bool) $this->is_stackable,
            'starts_at' => $this->starts_at?->toISO8601String(),
            'ends_at' => $this->ends_at?->toISO8601String(),
            'name' => $this->name,
            'description' => $this->description,
        ];
    }

    /**
     * The product/category restriction summary described in
     * contracts/api-contracts.md. Only rendered when the relation was
     * eager-loaded, so a list endpoint never triggers N+1.
     *
     * The `restricted_*` name lists are display-only additions for the
     * detail screens: id arrays stay for API compatibility, and the name
     * lists keep the same `whenLoaded` discipline (the controllers that load
     * the relations also load their translations — product/category names
     * are Astrotomic-translatable).
     */
    protected function restrictionFields(): array
    {
        return [
            'product_ids' => $this->whenLoaded('products', fn () => $this->products->pluck('id')),
            'category_ids' => $this->whenLoaded('categories', fn () => $this->categories->pluck('id')),
            'restricted_products' => $this->whenLoaded(
                'products',
                fn () => $this->products->map(fn ($product): array => [
                    'id' => $product->id,
                    'name' => $product->name,
                ])->values(),
            ),
            'restricted_categories' => $this->whenLoaded(
                'categories',
                fn () => $this->categories->map(fn ($category): array => [
                    'id' => $category->id,
                    'name' => $category->name,
                ])->values(),
            ),
            'products_count' => $this->whenCounted('products'),
            'categories_count' => $this->whenCounted('categories'),
        ];
    }
}
