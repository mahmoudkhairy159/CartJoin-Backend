<?php

declare(strict_types=1);

namespace Modules\Subscription\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Subscription\App\Enums\BillingCycle;
use Modules\Subscription\App\Models\SubscriptionPlan;
use Modules\Subscription\App\Support\PackageFeatureCatalog;

final class SubscriptionPlanSeeder extends Seeder
{
    public function run(): void
    {
        $store = [
            'en' => [
                'name' => 'Store',
                'description' => 'Sell your own products in a bilingual storefront. Manage stock, orders and payments with your team.',
            ],
            'ar' => [
                'name' => 'المتجر',
                'description' => 'بِع منتجاتك في متجر بالعربية والإنجليزية، وتابع المخزون والطلبات والمدفوعات مع فريقك.',
            ],
            'max_products' => 500,
            'max_staff' => 3,
            'max_vendors' => 0,
            'marketplace_enabled' => false,
        ];

        $marketplace = [
            'en' => [
                'name' => 'Marketplace',
                'description' => 'Bring independent sellers into one marketplace. Approve vendors, manage orders and track each seller’s earnings.',
            ],
            'ar' => [
                'name' => 'السوق متعدد البائعين',
                'description' => 'اجمع بائعين مستقلين في سوق واحد، ووافق على انضمامهم، وتابع الطلبات ومستحقات كل بائع.',
            ],
            'max_products' => 5000,
            'max_staff' => 10,
            'max_vendors' => 25,
            'marketplace_enabled' => true,
        ];

        DB::transaction(function () use ($store, $marketplace): void {
            $this->seedOffer('store-monthly', BillingCycle::MONTHLY, '499.00', $store);
            $this->seedOffer('store-annual', BillingCycle::ANNUAL, '4990.00', $store);
            $this->seedOffer('marketplace-monthly', BillingCycle::MONTHLY, '1499.00', $marketplace);
            $this->seedOffer('marketplace-annual', BillingCycle::ANNUAL, '14990.00', $marketplace);
        }, 3);
    }

    private function seedOffer(string $slug, BillingCycle $cycle, string $price, array $tier): void
    {
        $versions = SubscriptionPlan::query()->where('slug', $slug)->lockForUpdate()->get(['version', 'is_test']);

        // Draft and retired commercial versions preserve the operator's publication choices.
        SubscriptionPlan::query()->firstOrCreate(['slug' => $slug, 'is_test' => false], [
            'version' => (int) $versions->max('version') + 1,
            'billing_cycle' => $cycle,
            'currency_code' => 'EGP',
            'price' => $price,
            'trial_days' => 14,
            'grace_days' => 7,
            'is_published' => true,
            'is_active' => true,
            'feature_keys' => PackageFeatureCatalog::legacyKeys($tier['marketplace_enabled']),
            'feature_catalog_version' => PackageFeatureCatalog::VERSION,
            ...$tier,
        ]);
    }
}
