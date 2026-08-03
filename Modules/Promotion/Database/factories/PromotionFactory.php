<?php

declare(strict_types=1);

namespace Modules\Promotion\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Promotion\App\Enums\PromotionStatus;
use Modules\Promotion\App\Models\Promotion;

/**
 * @extends Factory<Promotion>
 */
class PromotionFactory extends Factory
{
    protected $model = Promotion::class;

    public function definition(): array
    {
        return [
            'tenant_id' => 1,
            'name' => $this->faker->words(3, true).' Promotion',
            'type' => $this->faker->randomElement(['percentage_discount', 'fixed_discount', 'free_shipping']),
            'status' => PromotionStatus::DRAFT->value,
            'starts_at' => now(),
            'ends_at' => now()->addDays(30),
            'priority' => $this->faker->numberBetween(0, 10),
            'is_stackable' => 1,
        ];
    }

    public function active(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PromotionStatus::ACTIVE->value,
        ]);
    }

    public function draft(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PromotionStatus::DRAFT->value,
        ]);
    }

    public function stackable(bool $stackable = true): static
    {
        return $this->state(fn (array $attributes) => [
            'is_stackable' => $stackable ? 1 : 0,
        ]);
    }
}
