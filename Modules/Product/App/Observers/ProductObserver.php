<?php

declare(strict_types=1);

namespace Modules\Product\App\Observers;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Modules\Product\App\Contracts\MerchantOfferEvidenceInterface;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Enums\ProductType;
use Modules\Product\App\Events\ProductPublished;
use Modules\Product\App\Events\ProductUnpublished;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;
use Modules\Subscription\App\Contracts\BillingNoticeServiceInterface;
use Modules\Subscription\App\Contracts\EntitlementServiceInterface;

class ProductObserver
{
    public function creating(Product $product): void
    {
        if (app()->bound(EntitlementServiceInterface::class)) {
            app(EntitlementServiceInterface::class)->assertCapacity((int) $product->tenant_id, 'products');
        }
    }

    /**
     * Auto-generate the default variant for simple products (product.md
     * Observers; spec REQ-017 needs a variant for storefront visibility).
     */
    public function created(Product $product): void
    {
        app(MerchantOfferEvidenceInterface::class)->created($product);
        if ($product->type === ProductType::SIMPLE) {
            $authUser = Auth::guard('tenant-api')->user() ?? Auth::guard('vendor-api')->user();

            $variantData = [
                'product_id' => $product->id,
                'tenant_id' => $product->tenant_id,
                'sku' => $product->sku ? $product->sku.'-DEFAULT' : null,
                'name' => null,
                'price' => 0,
                'is_active' => 1,
                'sort_order' => 0,
            ];

            if ($authUser !== null) {
                $variantData['created_by_id'] = $authUser->id;
                $variantData['created_by_type'] = get_class($authUser);
                $variantData['updated_by_id'] = $authUser->id;
                $variantData['updated_by_type'] = get_class($authUser);
            }

            ProductVariant::create($variantData);
        }

        if (! $product->deferQuotaWarning && app()->bound(BillingNoticeServiceInterface::class)) {
            app(BillingNoticeServiceInterface::class)->queueQuotaWarnings((int) $product->tenant_id, 'products');
        }
    }

    /**
     * Dispatch publish/unpublish events on status transitions (product.md).
     */
    public function updated(Product $product): void
    {
        app(MerchantOfferEvidenceInterface::class)->updated($product);
        if (! $product->wasChanged('status')) {
            return;
        }

        if ($product->status === ProductStatus::ACTIVE && $product->published_at !== null) {
            Event::dispatch(new ProductPublished($product));
            // getOriginal() applies the model's casts, so it hands back a
            // ProductStatus, not the int tryFrom() wants — passing it through
            // raised a TypeError and every status change away from ACTIVE
            // crashed instead of dispatching ProductUnpublished.
        } elseif ($this->originalStatus($product) === ProductStatus::ACTIVE) {
            Event::dispatch(new ProductUnpublished($product));
        }
    }

    /**
     * The status the product held before this update, as an enum.
     */
    private function originalStatus(Product $product): ?ProductStatus
    {
        $original = $product->getOriginal('status');

        if ($original instanceof ProductStatus) {
            return $original;
        }

        return $original === null ? null : ProductStatus::tryFrom((int) $original);
    }
}
