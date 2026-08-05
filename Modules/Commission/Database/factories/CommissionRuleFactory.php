<?php

declare(strict_types=1);

namespace Modules\Commission\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Commission\App\Enums\CommissionRuleStatus;
use Modules\Commission\App\Enums\CommissionRuleType;
use Modules\Commission\App\Models\CommissionRule;

/**
 * @extends Factory<CommissionRule>
 */
class CommissionRuleFactory extends Factory
{
    protected $model = CommissionRule::class;

    public function definition(): array
    {
        return [
            'tenant_id' => 1,
            'vendor_id' => null,
            'product_id' => null,
            'category_id' => null,
            'type' => CommissionRuleType::PERCENTAGE->value,
            'value' => $this->faker->randomFloat(2, 1, 20),
            'priority' => 0,
            'status' => CommissionRuleStatus::ACTIVE->value,
        ];
    }

    public function percentage(string $value = '10.00', int $priority = 0): static
    {
        return $this->state(fn () => [
            'type' => CommissionRuleType::PERCENTAGE->value,
            'value' => $value,
            'priority' => $priority,
        ]);
    }

    public function fixed(string $value = '5.00', int $priority = 0): static
    {
        return $this->state(fn () => [
            'type' => CommissionRuleType::FIXED->value,
            'value' => $value,
            'priority' => $priority,
        ]);
    }

    public function tenantScope(): static
    {
        return $this->state(fn () => [
            'vendor_id' => null,
            'product_id' => null,
            'category_id' => null,
        ]);
    }

    public function vendorScope(int $vendorId): static
    {
        return $this->state(fn () => [
            'vendor_id' => $vendorId,
            'product_id' => null,
            'category_id' => null,
        ]);
    }

    public function categoryScope(int $categoryId): static
    {
        return $this->state(fn () => [
            'vendor_id' => null,
            'product_id' => null,
            'category_id' => $categoryId,
        ]);
    }

    public function productScope(int $productId): static
    {
        return $this->state(fn () => [
            'vendor_id' => null,
            'product_id' => $productId,
            'category_id' => null,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['status' => CommissionRuleStatus::INACTIVE->value]);
    }
}
