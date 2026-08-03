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

    public function update(array $data, int $id): PaymentIntent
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
