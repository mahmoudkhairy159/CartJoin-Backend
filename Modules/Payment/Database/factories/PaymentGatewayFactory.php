<?php

declare(strict_types=1);

namespace Modules\Payment\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Models\PaymentGateway;

/**
 * @extends Factory<PaymentGateway>
 */
class PaymentGatewayFactory extends Factory
{
    protected $model = PaymentGateway::class;

    public function definition(): array
    {
        return [
            'tenant_id' => 1,
            'provider' => PaymentGatewayProvider::COD,
            'label' => $this->faker->words(3, true),
            'is_active' => true,
            'config' => null,
            'sort_order' => 0,
        ];
    }

    public function cod(): static
    {
        return $this->state(fn (array $attributes) => [
            'provider' => PaymentGatewayProvider::COD,
            'label' => 'Cash on Delivery',
        ]);
    }

    public function bankTransfer(): static
    {
        return $this->state(fn (array $attributes) => [
            'provider' => PaymentGatewayProvider::BANK_TRANSFER,
            'label' => 'Bank Transfer',
        ]);
    }

    public function paymob(array $config = []): static
    {
        $defaults = [
            'api_key' => 'test-api-key',
            'integration_id' => '12345',
            'hmac_secret' => 'test-hmac-secret',
        ];

        return $this->state(fn (array $attributes) => [
            'provider' => PaymentGatewayProvider::PAYMOB,
            'label' => 'Paymob',
            'config' => array_merge($defaults, $config),
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }
}
