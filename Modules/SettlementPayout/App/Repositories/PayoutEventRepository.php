<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\SettlementPayout\App\Contracts\PayoutEventRepositoryInterface;
use Modules\SettlementPayout\App\Models\PayoutEvent;

class PayoutEventRepository extends CustomBaseRepository implements PayoutEventRepositoryInterface
{
    public function record(array $attributes): void
    {
        PayoutEvent::create($attributes);
    }

    public function model(): string
    {
        return PayoutEvent::class;
    }

    protected function fileFields(): array
    {
        return [];
    }

    /**
     * Find an existing event by its idempotency key (REQ-058-015: duplicate
     * keys return the prior result without repeating the transition).
     */
    public function findByIdempotencyKey(string $key): ?PayoutEvent
    {
        return PayoutEvent::where('idempotency_key', $key)->first();
    }

    public function forPayout(int $tenantId, int $payoutId): array
    {
        return PayoutEvent::where('tenant_id', $tenantId)
            ->where('payout_id', $payoutId)
            ->orderBy('id')
            ->get()
            ->all();
    }

    public function history(int $tenantId, int $payoutId, int $perPage): LengthAwarePaginator
    {
        return PayoutEvent::where('tenant_id', $tenantId)->where('payout_id', $payoutId)
            ->latest('id')->paginate(max(1, min(100, $perPage)));
    }
}
