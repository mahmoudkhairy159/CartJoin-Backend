<?php

declare(strict_types=1);

namespace Modules\Order\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Order\App\Models\OrderNote;

/**
 * @extends Factory<OrderNote>
 */
class OrderNoteFactory extends Factory
{
    protected $model = OrderNote::class;

    public function definition(): array
    {
        return [
            'order_id' => 1,
            'tenant_id' => 1,
            'body' => $this->faker->sentence(),
            'is_internal' => false,
            'created_by_id' => 1,
            'created_by_type' => 'Modules\\User\\App\\Models\\User',
        ];
    }

    public function internal(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_internal' => true,
        ]);
    }

    public function external(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_internal' => false,
        ]);
    }

    public function createdBy(string $type, int $id): static
    {
        return $this->state(fn (array $attributes) => [
            'created_by_id' => $id,
            'created_by_type' => $type,
        ]);
    }
}
