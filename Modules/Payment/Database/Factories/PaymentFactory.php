<?php

declare(strict_types=1);

namespace Modules\Payment\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\Payment\App\Models\Payment;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    protected $model = Payment::class;

    public function definition(): array
    {
        return [
            'tenant_id' => 1,
            'order_id' => 1,
            'payment_intent_id' => null,
            'provider' => PaymentGatewayProvider::COD,
            'provider_transaction_id' => null,
            'amount' => $this->faker->randomFloat(2, 10, 500),
            'currency_id' => 1,
            'status' => PaymentStatus::PENDING,
            'paid_at' => null,
            'metadata' => null,
            'refunded_amount' => '0.00',
            'refunded_at' => null,
            'proof_path' => null,
            'confirmed_by_id' => null,
            'confirmed_by_type' => null,
        ];
    }

    public function cod(): static
    {
        return $this->state(fn (array $attributes) => [
            'provider' => PaymentGatewayProvider::COD,
        ]);
    }

    public function bankTransfer(): static
    {
        return $this->state(fn (array $attributes) => [
            'provider' => PaymentGatewayProvider::BANK_TRANSFER,
        ]);
    }

    public function paymob(): static
    {
        return $this->state(fn (array $attributes) => [
            'provider' => PaymentGatewayProvider::PAYMOB,
        ]);
    }

    public function awaitingConfirmation(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PaymentStatus::AWAITING_CONFIRMATION,
        ]);
    }

    public function pendingApproval(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PaymentStatus::PENDING_APPROVAL,
        ]);
    }

    public function paid(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PaymentStatus::PAID,
            'paid_at' => now(),
        ]);
    }

    public function failed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PaymentStatus::FAILED,
        ]);
    }
}
