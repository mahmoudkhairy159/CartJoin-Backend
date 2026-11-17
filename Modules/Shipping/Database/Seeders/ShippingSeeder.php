<?php

declare(strict_types=1);

namespace Modules\Shipping\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Area\App\Models\Country;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Core\Database\Seeders\Concerns\SeedsWithUtcTimestamps;
use Modules\Shipping\App\Enums\ShippingMethodType;
use Modules\Tenant\App\Models\Tenant;

/**
 * Egyptian domestic shipping zones/methods/rates for every demo tenant.
 *
 * Zone "Egypt Domestic" covers country EG with Standard (Bosta-style flat),
 * Free over 500 EGP, and Cairo pickup. Idempotent by EN zone/method name.
 */
class ShippingSeeder extends Seeder
{
    use ReportsSeederStatistics;
    use SeedsWithUtcTimestamps;

    public function run(): void
    {
        $tenants = Tenant::query()->get(['id']);
        $egypt = Country::query()->where('code', 'EG')->first(['id']);

        if ($tenants->isEmpty()) {
            $this->command?->warn('ShippingSeeder: no tenants — run TenantSeeder first.');

            return;
        }

        if ($egypt === null) {
            $this->command?->warn('ShippingSeeder: Egypt country missing — run CountrySeeder first.');

            return;
        }

        $zones = 0;
        $methods = 0;

        foreach ($tenants as $tenant) {
            $tenantId = (int) $tenant->id;
            $zoneId = $this->seedZone($tenantId, ['en' => 'Egypt Domestic', 'ar' => 'مصر — محلي'], $zones);
            $this->seedRegion($zoneId, Country::class, (int) $egypt->id);

            $standardId = $this->seedMethod(
                $tenantId,
                $zoneId,
                ['en' => 'Standard Delivery', 'ar' => 'توصيل قياسي'],
                ShippingMethodType::FLAT_RATE,
                4,
                'bosta',
                $methods
            );
            $this->seedRate($tenantId, $standardId, '45.00');

            $freeId = $this->seedMethod(
                $tenantId,
                $zoneId,
                ['en' => 'Free Delivery over 500 EGP', 'ar' => 'توصيل مجاني فوق ٥٠٠ جنيه'],
                ShippingMethodType::FREE,
                5,
                'bosta',
                $methods
            );
            $this->seedFreeRate($tenantId, $freeId, '500.00');

            $pickupId = $this->seedMethod(
                $tenantId,
                $zoneId,
                ['en' => 'Pickup — Cairo Branch', 'ar' => 'استلام من فرع القاهرة'],
                ShippingMethodType::PICKUP,
                0,
                null,
                $methods
            );
            $this->seedFreeRate($tenantId, $pickupId, null);
        }

        $this->seedStatistics('ShippingSeeder', [
            'Tenants' => $tenants->count(),
            'Zones seeded' => $zones,
            'Methods seeded' => $methods,
        ]);
    }

    /**
     * @param  array<string, string>  $names
     */
    private function seedZone(int $tenantId, array $names, int &$counter): int
    {
        $existing = DB::table('shipping_zone_translations as t')
            ->join('shipping_zones as z', 'z.id', '=', 't.shipping_zone_id')
            ->where('z.tenant_id', $tenantId)
            ->where('t.locale', 'en')
            ->where('t.name', $names['en'])
            ->value('z.id');

        if ($existing) {
            return (int) $existing;
        }

        $zoneId = (int) DB::table('shipping_zones')->insertGetId([
            'tenant_id' => $tenantId,
            'is_active' => 1,
            'sort_order' => 0,
            'created_at' => $this->seedNow(),
            'updated_at' => $this->seedNow(),
        ]);

        $this->seedTranslations('shipping_zone_translations', 'shipping_zone_id', $zoneId, $names);
        $counter++;

        return $zoneId;
    }

    private function seedRegion(int $zoneId, string $type, int $id): void
    {
        $exists = DB::table('shipping_zone_regions')
            ->where('shipping_zone_id', $zoneId)
            ->where('regionable_type', $type)
            ->where('regionable_id', $id)
            ->exists();

        if ($exists) {
            return;
        }

        DB::table('shipping_zone_regions')->insert([
            'shipping_zone_id' => $zoneId,
            'regionable_type' => $type,
            'regionable_id' => $id,
        ]);
    }

    /**
     * @param  array<string, string>  $names
     */
    private function seedMethod(
        int $tenantId,
        int $zoneId,
        array $names,
        ShippingMethodType $type,
        ?int $estimatedDays,
        ?string $carrier,
        int &$counter
    ): int {
        // One method per type within a zone; re-seeds update the stored
        // translations (names evolve — e.g. dropping the ETA parenthetical
        // that duplicated estimated_days) instead of inserting a second row.
        $existing = DB::table('shipping_methods')
            ->where('tenant_id', $tenantId)
            ->where('shipping_zone_id', $zoneId)
            ->where('type', $type->value)
            ->value('id');

        if ($existing) {
            foreach ($names as $locale => $name) {
                DB::table('shipping_method_translations')->updateOrInsert(
                    ['shipping_method_id' => $existing, 'locale' => $locale],
                    ['name' => $name],
                );
            }

            return (int) $existing;
        }

        $methodId = (int) DB::table('shipping_methods')->insertGetId([
            'tenant_id' => $tenantId,
            'shipping_zone_id' => $zoneId,
            'type' => $type->value,
            'is_active' => 1,
            'sort_order' => 0,
            'estimated_days' => $estimatedDays,
            'carrier' => $carrier,
            'created_at' => $this->seedNow(),
            'updated_at' => $this->seedNow(),
        ]);

        $this->seedTranslations('shipping_method_translations', 'shipping_method_id', $methodId, $names);
        $counter++;

        return $methodId;
    }

    private function seedRate(int $tenantId, int $methodId, string $rate): void
    {
        if (DB::table('shipping_rates')->where('shipping_method_id', $methodId)->where('tenant_id', $tenantId)->exists()) {
            return;
        }

        DB::table('shipping_rates')->insert([
            'shipping_method_id' => $methodId,
            'tenant_id' => $tenantId,
            'min_order_amount' => 0,
            'max_order_amount' => null,
            'min_weight' => null,
            'max_weight' => null,
            'rate' => $rate,
            'is_free' => 0,
            'created_at' => $this->seedNow(),
            'updated_at' => $this->seedNow(),
        ]);
    }

    private function seedFreeRate(int $tenantId, int $methodId, ?string $minOrderAmount): void
    {
        if (DB::table('shipping_rates')->where('shipping_method_id', $methodId)->where('tenant_id', $tenantId)->exists()) {
            return;
        }

        DB::table('shipping_rates')->insert([
            'shipping_method_id' => $methodId,
            'tenant_id' => $tenantId,
            'min_order_amount' => $minOrderAmount,
            'max_order_amount' => null,
            'min_weight' => null,
            'max_weight' => null,
            'rate' => '0.00',
            'is_free' => 1,
            'created_at' => $this->seedNow(),
            'updated_at' => $this->seedNow(),
        ]);
    }

    /**
     * @param  array<string, string>  $names
     */
    private function seedTranslations(string $table, string $fk, int $id, array $names): void
    {
        foreach ($names as $locale => $name) {
            DB::table($table)->updateOrInsert(
                [$fk => $id, 'locale' => $locale],
                ['name' => $name]
            );
        }
    }
}
