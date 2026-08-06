<?php

declare(strict_types=1);

namespace Modules\Order\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Models\OrderStatusHistory;

/**
 * @extends Factory<OrderStatusHistory>
 */
class OrderStatusHistoryFactory extends Factory
{
    protected $model = OrderStatusHistory::class;

    public function definition(): array
    {
        return [
            'order_id' => 1,
            'tenant_id' => 1,
            'from_status' => OrderStatus::PENDING->value,
            'to_status' => OrderStatus::CONFIRMED->value,
            'comment' => null,
            'changed_by_id' => null,
            'changed_by_type' => 'system',
            'created_at' => now(),
        ];
    }

    public function from(OrderStatus $from): static
    {
        return $this->state(fn (array $attributes) => [
            'from_status' => $from->value,
        ]);
    }

    public function to(OrderStatus $to): static
    {
        return $this->state(fn (array $attributes) => [
            'to_status' => $to->value,
        ]);
    }

    public function withComment(string $comment = 'Status updated.'): static
    {
        return $this->state(fn (array $attributes) => [
            'comment' => $comment,
        ]);
    }

    public function changedBy(string $type, int $id): static
    {
        return $this->state(fn (array $attributes) => [
            'changed_by_id' => $id,
            'changed_by_type' => $type,
        ]);
    }
}
