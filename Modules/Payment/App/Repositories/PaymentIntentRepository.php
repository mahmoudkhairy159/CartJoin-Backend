<?php

declare(strict_types=1);

namespace Modules\Payment\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Payment\App\Contracts\PaymentIntentRepositoryInterface;
use Modules\Payment\App\Models\PaymentIntent;

class PaymentIntentRepository extends CustomBaseRepository implements PaymentIntentRepositoryInterface
{
    public function model(): string
    {
        return PaymentIntent::class;
    }

    public function fileFields(): array
    {
        return [];
    }

    public function create(array $data): PaymentIntent
    {
        return parent::createOne($data);
    }

    /**
     * $id is intentionally untyped — BaseRepository::update(array $attributes, $id)
     * declares it without a type, and PHP's LSP override rules forbid a child
     * class from adding a parameter type a concrete parent left untyped
     * (unlike interfaces, this is a hard fatal error, not a lint warning).
     */
    public function update(array $data, $id): PaymentIntent
    {
        return parent::updateOne($data, $id);
    }

    public function findByProviderIntentId(string $provider, string $providerIntentId): ?PaymentIntent
    {
        return PaymentIntent::where('provider', $provider)
            ->where('provider_intent_id', $providerIntentId)
            ->first();
    }

    public function findByOrderId(int $orderId): ?PaymentIntent
    {
        return PaymentIntent::where('order_id', $orderId)
            ->latest()
            ->first();
    }
}
