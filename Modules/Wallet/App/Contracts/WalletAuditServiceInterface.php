<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Contracts;

use Modules\Wallet\App\Enums\WalletAuditOutcome;
use Modules\Wallet\App\Models\WalletAuditEvent;

interface WalletAuditServiceInterface
{
    public function record(
        int $tenantId,
        string $action,
        WalletAuditOutcome $outcome,
        ?string $targetType = null,
        ?string $targetPublicId = null,
        ?string $actorGuard = null,
        ?string $actorType = null,
        ?int $actorId = null,
        ?string $sourceEventKey = null,
        ?string $idempotencyKey = null,
        ?string $correlationId = null,
        ?string $beforeStatus = null,
        ?string $afterStatus = null,
        ?string $reasonCode = null,
        ?string $failureCode = null,
        ?string $amount = null,
        ?int $currencyId = null,
        ?int $walletAccountId = null,
        ?array $evidence = null,
    ): WalletAuditEvent;
}
