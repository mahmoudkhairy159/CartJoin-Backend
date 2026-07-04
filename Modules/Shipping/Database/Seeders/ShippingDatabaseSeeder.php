<?php

declare(strict_types=1);

namespace Modules\Shipping\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Shipping\App\Enums\ShippingMethodType;

/**
 * Seeds a representative shipping setup for the first tenant: one zone with
 * a country + state region, a flat-rate method + a free method + a pickup
 * method, and matching rate rules. Idempotent — keyed on (tenant_id) +
 * translated name (en).
 *
 * Names are inserted as translations for every configured locale
 * (config('translatable.locales')).
 */
class ShippingDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $tenantId = (int) DB::table('tenants')->value('id');
        if (! $tenantId) {
            return;
        }

        $country = DB::table('countries')->select('id')->first();
        $state = DB::table('states')->select('id')->first();

        $zoneId = $this->seedZone($tenantId, ['en' => 'Domestic', 'ar' => 'محلي']);

        if ($country) {
            $this->seedRegion($zoneId, 'country', $country->id);
        }
        if ($state) {
            $this->seedRegion($zoneId, 'state', $state->id);
        }

        $flatRateMethodId = $this->seedMethod(
            $tenantId,
            $zoneId,
            ['en' => 'Standard', 'ar' => 'قياسي'],
            ShippingMethodType::FLAT_RATE,
            3,
            'manual',
        );
        $this->seedRate($tenantId, $flatRateMethodId, '15.00');

        $freeMethodId = $this->seedMethod(
            $tenantId,
            $zoneId,
            ['en' => 'Free over 100', 'ar' => 'مجاني فوق 100'],
            ShippingMethodType::FREE,
            5,
            'manual',
        );
        $this->seedFreeRate($tenantId, $freeMethodId, '100.00');

        $pickupMethodId = $this->seedMethod(
            $tenantId,
            $zoneId,
            ['en' => 'Pickup', 'ar' => 'استلام'],
            ShippingMethodType::PICKUP,
            0,
            null,
        );
        $this->seedFreeRate($tenantId, $pickupMethodId, null);
    }

    /**
     * Seed a zone + its translations. Idempotency keyed on the EN name.
     */
    protected function seedZone(int $tenantId, array $names): int
    {
        $existing = DB::table('shipping_zone_translations')
            ->where('locale', 'en')
            ->where('name', $names['en'])
            ->value('shipping_zone_id');

        if ($existing) {
            return (int) $existing;
        }

        $zoneId = (int) DB::table('shipping_zones')->insertGetId([
            'tenant_id' => $tenantId,
            'is_active' => 1,
            'sort_order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->seedTranslations('shipping_zone_translations', 'shipping_zone_id', $zoneId, $names);

        return $zoneId;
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

    /**
     * Seed a method + its translations. Idempotency keyed on the EN name
     * within the tenant + zone.
     */
    protected function seedMethod(int $tenantId, int $zoneId, array $names, ShippingMethodType $type, ?int $estimatedDays, ?string $carrier): int
    {
        $existing = DB::table('shipping_method_translations')
            ->where('locale', 'en')
            ->where('name', $names['en'])
            ->value('shipping_method_id');

        if ($existing) {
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
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->seedTranslations('shipping_method_translations', 'shipping_method_id', $methodId, $names);

        return $methodId;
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

    /**
     * Insert one translation row per configured locale.
     *
     * @param  array<string,string>  $names  locale → name
     */
    protected function seedTranslations(string $table, string $foreignKey, int $foreignId, array $names): void
    {
        $locales = (array) config('translatable.locales', ['en']);
        $rows = [];
        foreach ($locales as $locale) {
            $rows[] = [
                $foreignKey => $foreignId,
                'locale' => $locale,
                'name' => $names[$locale] ?? $names['en'],
            ];
        }
        DB::table($table)->insert($rows);
    }
}
