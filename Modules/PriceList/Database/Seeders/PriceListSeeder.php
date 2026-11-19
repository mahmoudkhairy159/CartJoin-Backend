<?php

declare(strict_types=1);

namespace Modules\PriceList\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Core\Database\Seeders\Concerns\SeedsWithUtcTimestamps;
use Modules\Currency\App\Models\Currency;
use Modules\PriceList\App\Enums\PriceListAudience;
use Modules\PriceList\App\Models\PriceList;
use Modules\PriceList\App\Models\PriceListItem;
use Modules\PriceList\App\Models\UserGroup;
use Modules\Product\App\Models\ProductVariant;
use Modules\Tenant\App\Models\Tenant;

/**
 * B2B Egypt wholesale user group + EGP price list for first variants.
 */
class PriceListSeeder extends Seeder
{
    use ReportsSeederStatistics;
    use SeedsWithUtcTimestamps;

    public function run(): void
    {
        $egpId = Currency::query()->where('code', 'EGP')->value('id');
        $tenants = Tenant::query()->get(['id']);

        if ($tenants->isEmpty() || $egpId === null) {
            $this->command?->warn('PriceListSeeder: tenants or EGP missing.');

            return;
        }

        $lists = 0;
        $items = 0;

        foreach ($tenants as $tenant) {
            $group = UserGroup::withoutGlobalScopes()->firstOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'name' => 'Egypt Wholesale Buyers',
                ],
                [
                    'description' => 'B2B buyers (Cairo / Alexandria trade)',
                    'is_default' => 0,
                ]
            );

            $list = PriceList::withoutGlobalScopes()->firstOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'name' => 'EGP Wholesale 2026',
                ],
                [
                    'user_group_id' => $group->id,
                    'audience_type' => PriceListAudience::CUSTOMER_GROUP,
                    'currency_id' => $egpId,
                    'is_active' => 1,
                    'valid_from' => $this->seedToday(),
                    'valid_to' => $this->seedToday()->addYear(),
                ]
            );

            if ($list->wasRecentlyCreated) {
                $lists++;
            }

            $variants = ProductVariant::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->where('is_active', 1)
                ->orderBy('id')
                ->limit(8)
                ->get(['id', 'price']);

            foreach ($variants as $variant) {
                $base = (string) ($variant->price ?? '200.00');
                if (bccomp($base, '0', 2) !== 1) {
                    $base = '200.00';
                }

                $row = PriceListItem::query()->firstOrCreate(
                    [
                        'price_list_id' => $list->id,
                        'variant_id' => $variant->id,
                    ],
                    [
                        'price' => bcmul($base, '0.85', 2),
                        'min_quantity' => 5,
                    ]
                );

                if ($row->wasRecentlyCreated) {
                    $items++;
                }
            }
        }

        $this->seedStatistics('PriceListSeeder', [
            'Price lists created' => $lists,
            'Items created' => $items,
        ]);
    }
}
