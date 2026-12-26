<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Repositories;

use Modules\GiftCard\App\Contracts\GiftCardTransactionRepositoryInterface;
use Modules\GiftCard\App\Models\GiftCardTransaction;
use Modules\GiftCard\App\Repositories\Concerns\TenantScopedRepository;

final class GiftCardTransactionRepository extends TenantScopedRepository implements GiftCardTransactionRepositoryInterface
{
    public function model(): string
    {
        return GiftCardTransaction::class;
    }

    public function lockByKey(int $tenantId, string $key): ?GiftCardTransaction
    {
        return $this->queryForTenant($tenantId)->where('idempotency_key', $key)->lockForUpdate()->first();
    }

    public function appendEntry(int $tenantId, array $attributes): GiftCardTransaction
    {
        $entry = new GiftCardTransaction(['tenant_id' => $tenantId] + $attributes);
        $this->persist($entry);

        return $entry;
    }
}
