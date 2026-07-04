<?php

declare(strict_types=1);

namespace Modules\Shipping\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Seeds a representative shipping setup for the first tenant: one zone with
 * a country + state region, a flat-rate method + a free method, and matching
 * rate rules. Idempotent — keyed on (tenant_id, name) for zones and methods.
 */
class ShippingDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $tenantId = (int) DB::table('tenants')->value('id');
        if (! $tenantId) {
            return;
        }

        // Resolve a country + state for the region (fall back to first ones).
        $country = DB::table('countries')->select('id')->first();
        $state = DB::table('states')->select('id')->first();

        $zoneId = $this->seedZone($tenantId, 'Domestic');

        if ($country) {
            $this->seedRegion($zoneId, 'country', $country->id);
        }
        if ($state) {
            $this->seedRegion($zoneId, 'state', $state->id);
        }

        $flatRateMethodId = $this->seedMethod($tenantId, $zoneId, 'Standard', 'flat_rate', 3, 'manual');
        $this->seedRate($tenantId, $flatRateMethodId, '15.00');

        $freeMethodId = $this->seedMethod($tenantId, $zoneId, 'Free over 100', 'free', 5, 'manual');
        $this->seedFreeRate($tenantId, $freeMethodId, '100.00');

        $pickupMethodId = $this->seedMethod($tenantId, $zoneId, 'Pickup', 'pickup', 0, null);
        $this->seedFreeRate($tenantId, $pickupMethodId, null);
    }

    protected function seedZone(int $tenantId, string $name): int
    {
        $existing = DB::table('shipping_zones')
            ->where('tenant_id', $tenantId)
            ->where('name', $name)
            ->value('id');

        if ($existing) {
            return (int) $existing;
        }

        return (int) DB::table('shipping_zones')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => $name,
            'is_active' => 1,
            'sort_order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function seedRegion(int $zoneId, string $type, int $id): void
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

    protected function seedMethod(int $tenantId, int $zoneId, string $name, string $type, ?int $estimatedDays, ?string $carrier): int
    {
        $existing = DB::table('shipping_methods')
            ->where('tenant_id', $tenantId)
            ->where('shipping_zone_id', $zoneId)
            ->where('name', $name)
            ->value('id');

        if ($existing) {
            return (int) $existing;
        }

        return (int) DB::table('shipping_methods')->insertGetId([
            'tenant_id' => $tenantId,
            'shipping_zone_id' => $zoneId,
            'name' => $name,
            'type' => $type,
            'is_active' => 1,
            'sort_order' => 0,
            'estimated_days' => $estimatedDays,
            'carrier' => $carrier,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function seedRate(int $tenantId, int $methodId, string $rate): void
    {
        $exists = DB::table('shipping_rates')
            ->where('shipping_method_id', $methodId)
            ->where('tenant_id', $tenantId)
            ->exists();

        if ($exists) {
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
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function seedFreeRate(int $tenantId, int $methodId, ?string $minOrderAmount): void
    {
        $exists = DB::table('shipping_rates')
            ->where('shipping_method_id', $methodId)
            ->where('tenant_id', $tenantId)
            ->exists();

        if ($exists) {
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
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
