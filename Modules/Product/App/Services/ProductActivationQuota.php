<?php

declare(strict_types=1);

namespace Modules\Product\App\Services;

use Illuminate\Support\Facades\DB;
use Modules\Product\App\Contracts\VendorPublicationRequirementsInterface;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Models\Product;
use Modules\Settings\App\Contracts\PlatformSettingServiceInterface;
use Modules\Subscription\App\Contracts\EntitlementServiceInterface;
use Modules\Subscription\App\Exceptions\SubscriptionRuleViolation;
use Modules\Tenant\App\Contracts\CommercePolicyInterface;
use Modules\Tenant\App\Enums\CommerceMode;

final class ProductActivationQuota
{
    public function __construct(private readonly PlatformSettingServiceInterface $settings) {}

    public function ensureCapacity(Product $product, bool $forceReadiness = false): void
    {
        if ($product->status === ProductStatus::ACTIVE && ($forceReadiness || ! $product->exists || $product->isDirty(['status', 'published_at', 'tenant_id', 'vendor_id']))
            && ! app(EntitlementServiceInterface::class)->canStartSales((int) $product->tenant_id)) {
            throw new SubscriptionRuleViolation('service_restricted', 'status', __('subscription::app.sales-restricted'));
        }
        if ($product->vendor_id !== null && ($forceReadiness || ! $product->exists || $product->isDirty(['vendor_id', 'tenant_id']) || ($product->status === ProductStatus::ACTIVE && $product->isDirty(['status', 'published_at'])))) {
            $policy = app(CommercePolicyInterface::class);
            $mode = $policy->lockMode((int) $product->tenant_id);
            $entitlements = app(EntitlementServiceInterface::class);
            if ($mode === CommerceMode::STORE || ! $entitlements->marketplaceAllowed((int) $product->tenant_id) || ! $entitlements->canStartSales((int) $product->tenant_id)
                || ($product->status === ProductStatus::ACTIVE && ! $policy->canSellVendor((int) $product->tenant_id, (int) $product->vendor_id))) {
                throw new SubscriptionRuleViolation('marketplace_required', 'vendor_id', __('tenant::app.commerce.marketplace-required'));
            }
            if ($product->status === ProductStatus::ACTIVE) {
                app(VendorPublicationRequirementsInterface::class)->assertEligible($product);
            }
        }
        if ($product->vendor_id === null || $product->status !== ProductStatus::ACTIVE
            || ($product->exists && ! $product->isDirty(['status', 'vendor_id', 'tenant_id']))) {
            return;
        }

        $limit = (int) $this->settings->get('max_products_per_vendor');
        if ($limit <= 0) {
            return;
        }

        // Create, update, publish and import hold this lock through the write.
        DB::table('tenants')->where('id', $product->tenant_id)->lockForUpdate()->first();
        $active = DB::table('products')
            ->where('tenant_id', $product->tenant_id)
            ->where('vendor_id', $product->vendor_id)
            ->where('status', ProductStatus::ACTIVE->value)
            ->when($product->exists, fn ($query) => $query->where('id', '!=', $product->id))
            ->limit($limit)
            ->lockForUpdate()
            ->pluck('id')
            ->count();

        if ($active >= $limit) {
            throw new SubscriptionRuleViolation('platform_capacity_exceeded', 'status',
                __('product::app.products.active-limit-reached', ['limit' => $limit]));
        }
    }
}
