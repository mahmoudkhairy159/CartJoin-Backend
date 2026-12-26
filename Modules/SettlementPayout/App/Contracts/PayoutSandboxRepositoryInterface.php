<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Contracts;

use Modules\SettlementPayout\App\Models\PayoutSandboxAttempt;

interface PayoutSandboxRepositoryInterface
{
    public function createAttempt(array $attributes): PayoutSandboxAttempt;

    public function forId(int $tenantId, int $id): PayoutSandboxAttempt;

    public function forPayout(int $tenantId, int $id): ?PayoutSandboxAttempt;

    public function forReference(int $tenantId, string $reference): ?PayoutSandboxAttempt;

    public function retainNotification(PayoutSandboxAttempt $attempt, int $sequence, string $digest): bool;

    public function persist(PayoutSandboxAttempt $attempt): void;
}
