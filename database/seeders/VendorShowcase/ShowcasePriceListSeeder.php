<?php

declare(strict_types=1);

namespace Database\Seeders\VendorShowcase;

use Illuminate\Database\Seeder;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Core\Database\Seeders\Concerns\SeedsWithUtcTimestamps;
use Modules\Currency\App\Models\Currency;
use Modules\PriceList\App\Models\PriceList;
use Modules\PriceList\App\Models\PriceListItem;
use Modules\PriceList\App\Models\UserGroup;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Models\Vendor;

/**
 * `price_lists`/`price_list_items` have no vendor-scoping column at all
 * (schema is tenant + `user_group_id` only), and `PriceListSeeder`'s
 * generic "EGP Wholesale 2026" list for TEN001 only ever covers that
 * tenant's *first* 8 variants by id — the showcase catalog's variants are
 * created after every other seeded product, so none of them land in that
 * window. This seeder adds a dedicated wholesale-buyer price list scoped
 * to this tenant (the closest the schema gets to "vendor-scoped": a group
 * whose buyers are meant to source from this vendor) with override rows
 * for 3 showcase variants, so `price_list_items` isn't empty for this
 * vendor's catalog.
 */
class ShowcasePriceListSeeder extends Seeder
{
    use ReportsSeederStatistics;
    use SeedsWithUtcTimestamps;

    private const GROUP_NAME = 'Nile Supplies Wholesale Buyers';

    private const LIST_NAME = 'Nile Supplies Vendor Price List';

    public function run(): void
    {
        $tenant = Tenant::query()->where('code', ShowcaseCatalogSeeder::TENANT_CODE)->first();
        $vendor = Vendor::withoutGlobalScopes()->where('slug', ShowcaseCatalogSeeder::VENDOR_SLUG)->first();
        $egpId = Currency::query()->where('code', 'EGP')->value('id');

        if (! $tenant || ! $vendor || $egpId === null) {
            $this->command?->warn('ShowcasePriceListSeeder: anchor tenant/vendor or EGP currency not found.');

            return;
        }

        $group = UserGroup::withoutGlobalScopes()->firstOrCreate(
            [
                'tenant_id' => $tenant->id,
                'name' => self::GROUP_NAME,
            ],
            [
                'description' => 'B2B buyers sourcing directly from the '.$vendor->slug.' showcase vendor.',
                'is_default' => 0,
            ]
        );

        $list = PriceList::withoutGlobalScopes()->firstOrCreate(
            [
                'tenant_id' => $tenant->id,
                'name' => self::LIST_NAME,
            ],
            [
                'user_group_id' => $group->id,
                'currency_id' => $egpId,
                'is_active' => 1,
                'valid_from' => $this->seedToday(),
                'valid_to' => $this->seedToday()->addYear(),
            ]
        );

        $variants = ProductVariant::withoutGlobalScopes()
            ->whereIn('product_id', Product::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->where('vendor_id', $vendor->id)
                ->where('sku', 'like', ShowcaseCatalogSeeder::SKU_PREFIX.'%')
                ->orderBy('id')
                ->pluck('id'))
            ->orderBy('id')
            ->limit(3)
            ->get(['id', 'price']);

        if ($variants->isEmpty()) {
            $this->command?->warn('ShowcasePriceListSeeder: run ShowcaseCatalogSeeder first (no showcase variants found).');

            return;
        }

        $itemsCreated = 0;

        foreach ($variants as $variant) {
            $base = (string) $variant->price;
            $item = PriceListItem::query()->firstOrCreate(
                [
                    'price_list_id' => $list->id,
                    'variant_id' => $variant->id,
                ],
                [
                    // 12% off list price for a qualifying wholesale quantity.
                    'price' => bcmul($base, '0.88', 2),
                    'min_quantity' => 5,
                ]
            );

            if ($item->wasRecentlyCreated) {
                $itemsCreated++;
            }
        }

        $this->seedStatistics('ShowcasePriceListSeeder', [
            'Tenant' => $tenant->code,
            'Vendor' => $vendor->slug,
            'User group' => $group->name,
            'Price list' => $list->name,
            'Items created' => $itemsCreated,
        ]);
    }
}
