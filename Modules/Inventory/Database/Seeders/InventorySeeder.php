<?php

declare(strict_types=1);

namespace Modules\Inventory\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Core\Database\Seeders\Concerns\SeedsWithUtcTimestamps;
use Modules\Inventory\App\Enums\InventoryLocationType;
use Modules\Inventory\App\Models\InventoryBalance;
use Modules\Inventory\App\Models\InventoryLocation;
use Modules\Product\App\Models\ProductVariant;
use Modules\Tenant\App\Models\Tenant;

/**
 * Egyptian warehouse/store locations + stock balances for published variants.
 *
 * Seeds for every demo tenant: Cairo (10th of Ramadan) warehouse, Giza
 * showroom, and Alexandria virtual buffer. Balances cover up to 40 variants
 * per tenant so carts/orders have stock without flooding the DB.
 */
class InventorySeeder extends Seeder
{
    use ReportsSeederStatistics;
    use SeedsWithUtcTimestamps;

    public function run(): void
    {
        $tenants = Tenant::query()->get(['id']);

        if ($tenants->isEmpty()) {
            $this->command?->warn('InventorySeeder: no tenants — run TenantSeeder first.');

            return;
        }

        $locationsCreated = 0;
        $balancesCreated = 0;

        foreach ($tenants as $tenant) {
            $locations = $this->seedLocations((int) $tenant->id, $locationsCreated);

            $variants = ProductVariant::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->where('is_active', 1)
                ->orderBy('id')
                ->limit(40)
                ->get(['id']);

            $primary = $locations['CAI-WH'] ?? null;
            if ($primary === null || $variants->isEmpty()) {
                continue;
            }

            foreach ($variants as $index => $variant) {
                $onHand = 25 + (($index * 7) % 120);
                $balance = InventoryBalance::withoutGlobalScopes()->firstOrCreate(
                    [
                        'tenant_id' => $tenant->id,
                        'variant_id' => $variant->id,
                        'location_id' => $primary->id,
                    ],
                    [
                        'on_hand' => $onHand,
                        'reserved' => 0,
                        'low_stock_threshold' => 5,
                    ]
                );

                if ($balance->wasRecentlyCreated) {
                    $balancesCreated++;
                }
            }
        }

        $this->seedStatistics('InventorySeeder', [
            'Tenants' => $tenants->count(),
            'Locations created/updated pass' => $locationsCreated,
            'Balances created' => $balancesCreated,
            'Locations in DB' => InventoryLocation::withoutGlobalScopes()->count(),
            'Balances in DB' => InventoryBalance::withoutGlobalScopes()->count(),
        ]);
    }

    /**
     * @return array<string, InventoryLocation>
     */
    private function seedLocations(int $tenantId, int &$created): array
    {
        $definitions = [
            [
                'code' => 'CAI-WH',
                'type' => InventoryLocationType::WAREHOUSE,
                'name:en' => 'Cairo — 10th of Ramadan Warehouse',
                'name:ar' => 'القاهرة — مستودع العاشر من رمضان',
            ],
            [
                'code' => 'GIZ-ST',
                'type' => InventoryLocationType::STORE,
                'name:en' => 'Giza — Mohandessin Showroom',
                'name:ar' => 'الجيزة — معرض المهندسين',
            ],
            [
                'code' => 'ALX-VT',
                'type' => InventoryLocationType::VIRTUAL,
                'name:en' => 'Alexandria — Virtual Buffer',
                'name:ar' => 'الإسكندرية — مخزون افتراضي',
            ],
        ];

        $map = [];

        foreach ($definitions as $definition) {
            $location = InventoryLocation::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('code', $definition['code'])
                ->first();

            if ($location === null) {
                $location = new InventoryLocation;
                $location->tenant_id = $tenantId;
                $location->code = $definition['code'];
                $created++;
            }

            $location->type = $definition['type'];
            $location->is_active = 1;
            $location->translateOrNew('en')->name = $definition['name:en'];
            $location->translateOrNew('ar')->name = $definition['name:ar'];
            $location->save();

            $map[$definition['code']] = $location;
        }

        return $map;
    }
}
