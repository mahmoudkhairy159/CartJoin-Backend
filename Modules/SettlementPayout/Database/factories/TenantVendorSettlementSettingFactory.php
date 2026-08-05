<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\SettlementPayout\App\Enums\SettlementCadence;
use Modules\SettlementPayout\App\Models\TenantVendorSettlementSetting;

/**
 * @extends Factory<TenantVendorSettlementSetting>
 */
class TenantVendorSettlementSettingFactory extends Factory
{
    protected $model = TenantVendorSettlementSetting::class;

    public function definition(): array
    {
        return [
            'tenant_id' => $this->faker->randomNumber(5, false),
            'vendor_id' => $this->faker->randomNumber(5, false),
            'currency_id' => $this->faker->randomNumber(2, false),
            'cadence' => $this->faker->randomElement(SettlementCadence::getValues()),
            'timezone' => 'UTC',
            'closing_day' => 1,
            'payout_delay_days' => 0,
            'minimum_payout_amount' => '0.00',
            'is_enabled' => true,
        ];
    }
}
