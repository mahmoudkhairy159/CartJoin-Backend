<?php

declare(strict_types=1);

namespace Modules\Commission\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Commission\App\Enums\CommissionResolutionSource;
use Modules\Commission\App\Enums\CommissionRuleType;
use Modules\Commission\App\Enums\CommissionStatus;
use Modules\Commission\App\Models\OrderItemCommission;

/**
 * @extends Factory<OrderItemCommission>
 */
class OrderItemCommissionFactory extends Factory
{
    protected $model = OrderItemCommission::class;

    public function definition(): array
    {
        return [
            'tenant_id' => 1,
            'order_id' => 1,
            'order_item_id' => 1,
            'vendor_id' => 1,
            'gross_amount' => '100.00',
            'commission_base_amount' => '100.00',
            'commission_amount' => '10.00',
            'commission_percentage' => '10.00',
            'commission_type' => CommissionRuleType::PERCENTAGE->value,
            'commission_value' => '10.00',
            'commission_rule_id' => null,
            'resolution_source' => CommissionResolutionSource::TENANT_RULE->value,
            'resolution_trace' => null,
            'base_components' => null,
            'currency_id' => 1,
            'status' => CommissionStatus::PENDING->value,
            'settled_at' => null,
        ];
    }
}
