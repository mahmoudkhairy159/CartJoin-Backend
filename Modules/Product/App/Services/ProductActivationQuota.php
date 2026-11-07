<?php

declare(strict_types=1);

namespace Modules\Product\App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Models\Product;
use Modules\Settings\App\Contracts\PlatformSettingServiceInterface;

final class ProductActivationQuota
{
    public function __construct(private readonly PlatformSettingServiceInterface $settings) {}

    public function ensureCapacity(Product $product): void
    {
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
            throw ValidationException::withMessages([
                'status' => __('product::app.products.active-limit-reached', ['limit' => $limit]),
            ]);
        }
    }
}
