<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Contracts;

use Modules\SettlementPayout\App\Models\PayoutSandboxAttempt;

interface AdyenPayoutSandboxServiceInterface
{
    public function request(int $tenantId, int $payoutId): PayoutSandboxAttempt;

    public function check(int $tenantId, int $payoutId): PayoutSandboxAttempt;

    public function run(int $tenantId, int $attemptId, bool $allowSend): void;

    public function receive(string $body, string $protocol, string $signature): void;
}
