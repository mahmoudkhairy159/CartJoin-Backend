<?php

declare(strict_types=1);

namespace Modules\Product\App\Observers;

use Illuminate\Support\Facades\Event;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Enums\ProductType;
use Modules\Product\App\Events\ProductPublished;
use Modules\Product\App\Events\ProductUnpublished;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;

class ProductObserver
{
    /**
     * Auto-generate the default variant for simple products (product.md
     * Observers; spec REQ-017 needs a variant for storefront visibility).
     */
    public function created(Product $product): void
    {
        if ($product->type === ProductType::SIMPLE) {
            ProductVariant::create([
                'product_id' => $product->id,
                'tenant_id' => $product->tenant_id,
                'sku' => $product->sku ? $product->sku.'-DEFAULT' : null,
                'name' => null,
                'price' => 0,
                'is_active' => 1,
                'sort_order' => 0,
            ]);
        }
    }

    /**
     * Dispatch publish/unpublish events on status transitions (product.md).
     */
    public function updated(Product $product): void
    {
        if (! $product->wasChanged('status')) {
            return;
        }

        if ($product->status === ProductStatus::ACTIVE && $product->published_at !== null) {
            Event::dispatch(new ProductPublished($product));
        } elseif ($product->getOriginal('status') === ProductStatus::ACTIVE) {
            Event::dispatch(new ProductUnpublished($product));
        }
    }
}
