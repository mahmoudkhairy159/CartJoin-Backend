<?php

namespace Modules\Pricing\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Pricing\App\Enums\ProductPriceType;
use Modules\Pricing\App\Models\ProductPrice;

class PricingDatabaseSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * Seeds sample REGULAR tier prices for the first variant of the first
     * tenant, plus a wholesale tier demonstrating min_quantity. Only runs if
     * the dependent rows exist (Product, Tenant).
     */
    public function run(): void
    {
        $tenantId = \DB::table('tenants')->value('id');
        $variantId = \DB::table('product_variants')->value('id');

        if (! $tenantId || ! $variantId) {
            return;
        }

        ProductPrice::query()->insertOrIgnore([
            [
                'variant_id' => $variantId,
                'tenant_id' => $tenantId,
                'vendor_id' => null,
                'type' => ProductPriceType::REGULAR->value,
                'price' => 19.99,
                'min_quantity' => 1,
                'start_at' => null,
                'end_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'variant_id' => $variantId,
                'tenant_id' => $tenantId,
                'vendor_id' => null,
                'type' => ProductPriceType::WHOLESALE->value,
                'price' => 15.00,
                'min_quantity' => 10,
                'start_at' => null,
                'end_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
    }
}
