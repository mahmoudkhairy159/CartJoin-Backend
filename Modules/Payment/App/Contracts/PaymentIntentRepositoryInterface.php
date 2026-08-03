<?php

declare(strict_types=1);

namespace Modules\Payment\App\Contracts;

use Modules\Payment\App\Models\PaymentIntent;

/**
 * Repository contract for PaymentIntent.
 */
interface PaymentIntentRepositoryInterface
{
    /**
     * Create a payment intent.
     */
    public function create(array $data): PaymentIntent;

    /**
     * Update a payment intent.
     */
    public function update(array $data, int $id): PaymentIntent;

    /**
     * Find by provider + provider intent ID (for webhook resolution).
     */
    public function findByProviderIntentId(string $provider, string $providerIntentId): ?PaymentIntent;

    /**
     * Find by order ID.
     */
    public function findByOrderId(int $orderId): ?PaymentIntent;
}
