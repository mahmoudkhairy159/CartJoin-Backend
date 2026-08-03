<?php

declare(strict_types=1);

namespace Modules\Payment\App\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Payment\App\Contracts\PaymentRepositoryInterface;
use Modules\Payment\App\Models\Payment;

class PaymentRepository extends CustomBaseRepository implements PaymentRepositoryInterface
{
    public function model(): string
    {
        return Payment::class;
    }

    public function fileFields(): array
    {
        return [];
    }

    public function list(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return Payment::where('tenant_id', $tenantId)
            ->filter($filters)
            ->latest()
            ->paginate($perPage);
    }

    public function findById(int $id, int $tenantId): Payment
    {
        return Payment::where('id', $id)
            ->where('tenant_id', $tenantId)
            ->firstOrFail();
    }

    public function findByIdGlobal(int $id): Payment
    {
        return Payment::where('id', $id)->firstOrFail();
    }

    public function create(array $data): Payment
    {
        return parent::createOne($data);
    }

    public function update(array $data, int $id): Payment
    {
        return parent::updateOne($data, $id);
    }

    public function findByIdForUser(int $id, int $userId): Payment
    {
        return Payment::where('id', $id)
            ->whereHas('order', function ($query) use ($userId): void {
                $query->where('user_id', $userId);
            })
            ->firstOrFail();
    }

    public function findByProviderTransactionId(string $provider, string $providerTransactionId): ?Payment
    {
        return Payment::where('provider', $provider)
            ->where('provider_transaction_id', $providerTransactionId)
            ->first();
    }
}
