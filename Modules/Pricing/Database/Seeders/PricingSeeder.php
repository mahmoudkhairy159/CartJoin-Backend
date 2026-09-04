<?php

declare(strict_types=1);

namespace Modules\Pricing\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Core\Database\Seeders\Concerns\SeedsWithUtcTimestamps;
use Modules\Pricing\App\Enums\ProductPriceType;
use Modules\Pricing\App\Models\ProductPrice;
use Modules\Product\App\Models\ProductVariant;
use Modules\Tenant\App\Models\Tenant;

/**
 * Wholesale tier prices (EGP) for the first variants of each tenant.
 */
class PricingSeeder extends Seeder
{
    use ReportsSeederStatistics;
    use SeedsWithUtcTimestamps;

    public function run(): void
    {
        $tenants = Tenant::query()->limit(10)->get(['id']);

        if ($tenants->isEmpty()) {
            $this->command?->warn('PricingSeeder: no tenants.');

            return;
        }

        $created = 0;

        foreach ($tenants as $tenant) {
            $variants = ProductVariant::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->where('is_active', 1)
                ->orderBy('id')
                ->limit(10)
                ->get(['id', 'price']);

            foreach ($variants as $variant) {
                $base = (string) ($variant->price ?? '100.00');
                if (bccomp($base, '0', 2) !== 1) {
                    $base = '199.00';
                }

                $wholesale = bcmul($base, '0.90', 2);

                foreach (
                    [
                        ['type' => ProductPriceType::REGULAR, 'price' => $base, 'min' => 1],
                        ['type' => ProductPriceType::WHOLESALE, 'price' => $wholesale, 'min' => 10],
                    ] as $tier
                ) {
                    $row = ProductPrice::withoutGlobalScopes()->firstOrCreate(
                        [
                            'tenant_id' => $tenant->id,
                            'variant_id' => $variant->id,
                            'vendor_id' => null,
                            'type' => $tier['type']->value,
                            'min_quantity' => $tier['min'],
                        ],
                        [
                            'price' => $tier['price'],
                            'start_at' => null,
                            'end_at' => null,
                        ]
                    );

                    if ($row->wasRecentlyCreated) {
                        $created++;
                    }
                }
            }
        }

        $this->seedStatistics('PricingSeeder', [
            'Price rows created' => $created,
            'Prices in DB' => ProductPrice::withoutGlobalScopes()->count(),
        ]);
    }
}
