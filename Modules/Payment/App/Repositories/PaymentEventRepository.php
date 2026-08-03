<?php

declare(strict_types=1);

namespace Modules\Payment\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Payment\App\Contracts\PaymentEventRepositoryInterface;
use Modules\Payment\App\Models\PaymentEvent;

class PaymentEventRepository extends CustomBaseRepository implements PaymentEventRepositoryInterface
{
    public function model(): string
    {
        return PaymentEvent::class;
    }

    public function fileFields(): array
    {
        return [];
    }

    public function create(array $data): PaymentEvent
    {
        return parent::createOne($data);
    }

    public function findByIdempotencyKey(string $idempotencyKey): ?PaymentEvent
    {
        return PaymentEvent::where('idempotency_key', $idempotencyKey)->first();
    }

    public function markProcessed(int $id): void
    {
        PaymentEvent::where('id', $id)->update([
            'processed' => true,
            'processed_at' => now(),
        ]);
    }
}
