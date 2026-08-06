<?php

declare(strict_types=1);

namespace Modules\Order\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\PaymentStatus;
use Modules\Order\App\Enums\ShippingStatus;
use Modules\Order\App\Models\Order;

/**
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    protected $model = Order::class;

    public function definition(): array
    {
        return [
            'tenant_id' => 1,
            'user_id' => 1,
            'order_number' => '001-'.now()->format('Ym').'-'.str_pad((string) $this->faker->unique()->numberBetween(1, 99999), 5, '0', STR_PAD_LEFT),
            'status' => OrderStatus::PENDING->value,
            'currency_id' => 1,
            'subtotal' => $this->faker->randomFloat(2, 10, 500),
            'discount_total' => '0.00',
            'coupon_id' => null,
            'coupon_code' => null,
            'coupon_discount' => '0.00',
            'tax_total' => $this->faker->randomFloat(2, 1, 50),
            'shipping_total' => $this->faker->randomFloat(2, 0, 30),
            'grand_total' => '0.00',
            'payment_status' => PaymentStatus::PENDING->value,
            'shipping_status' => ShippingStatus::PENDING->value,
            'placed_at' => now(),
            'idempotency_key' => $this->faker->unique()->uuid(),
        ];
    }

    public function confirmed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => OrderStatus::CONFIRMED->value,
            'payment_status' => PaymentStatus::PAID->value,
        ]);
    }

    public function processing(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => OrderStatus::PROCESSING->value,
        ]);
    }

    public function shipped(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => OrderStatus::SHIPPED->value,
            'shipping_status' => ShippingStatus::SHIPPED->value,
        ]);
    }

    public function delivered(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => OrderStatus::DELIVERED->value,
            'shipping_status' => ShippingStatus::DELIVERED->value,
        ]);
    }

    public function cancelled(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => OrderStatus::CANCELLED->value,
        ]);
    }

    public function paid(): static
    {
        return $this->state(fn (array $attributes) => [
            'payment_status' => PaymentStatus::PAID->value,
        ]);
    }

    public function paymentFailed(): static
    {
        return $this->state(fn (array $attributes) => [
            'payment_status' => PaymentStatus::FAILED->value,
        ]);
    }

    public function withCoupon(): static
    {
        return $this->state(fn (array $attributes) => [
            'coupon_id' => 1,
            'coupon_code' => 'SAVE10',
            'coupon_discount' => $this->faker->randomFloat(2, 5, 50),
        ]);
    }
}
