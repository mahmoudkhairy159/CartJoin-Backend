<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Repositories;

use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\SettlementPayout\App\Contracts\PayoutSandboxRepositoryInterface;
use Modules\SettlementPayout\App\Models\PayoutSandboxAttempt;

final class PayoutSandboxRepository extends CustomBaseRepository implements PayoutSandboxRepositoryInterface
{
    public function createAttempt(array $attributes): PayoutSandboxAttempt
    {
        return $this->create($attributes);
    }

    public function model(): string
    {
        return PayoutSandboxAttempt::class;
    }

    protected function fileFields(): array
    {
        return [];
    }

    public function forId(int $tenantId, int $id): PayoutSandboxAttempt
    {
        return PayoutSandboxAttempt::where('tenant_id', $tenantId)->findOrFail($id);
    }

    public function forPayout(int $tenantId, int $id): ?PayoutSandboxAttempt
    {
        return PayoutSandboxAttempt::where('tenant_id', $tenantId)->where('payout_id', $id)->first();
    }

    public function forReference(int $tenantId, string $reference): ?PayoutSandboxAttempt
    {
        return PayoutSandboxAttempt::where('tenant_id', $tenantId)->where('reference', $reference)->first();
    }

    public function retainNotification(PayoutSandboxAttempt $attempt, int $sequence, string $digest): bool
    {
        return DB::table('payout_sandbox_notifications')->insertOrIgnore([
            'tenant_id' => $attempt->tenant_id, 'attempt_id' => $attempt->id, 'sequence' => $sequence,
            'body_digest' => $digest, 'received_at' => now(),
        ]) === 1;
    }

    public function persist(PayoutSandboxAttempt $attempt): void
    {
        $attempt->save();
    }
}
