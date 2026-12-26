<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Services;

use Illuminate\Support\Str;
use Modules\Wallet\App\Contracts\WalletAuditEventRepositoryInterface;
use Modules\Wallet\App\Contracts\WalletAuditServiceInterface;
use Modules\Wallet\App\Enums\WalletAuditOutcome;
use Modules\Wallet\App\Models\WalletAuditEvent;

/**
 * Append-only durable audit recorder (T040).
 *
 * Mirrors Loyalty's audit pattern: redacts sensitive keys from before/after
 * evidence and writes a single immutable row per privileged action.
 */
final class WalletAuditService implements WalletAuditServiceInterface
{
    /** Keys stripped from evidence payloads before persistence. */
    private const SENSITIVE_KEYS = ['password', 'token', 'secret', 'code_digest', 'pin', 'status_note', 'note'];

    public function __construct(
        private readonly WalletAuditEventRepositoryInterface $audit,
    ) {}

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
    ): WalletAuditEvent {
        return $this->audit->appendEvent($tenantId, [
            'public_id' => (string) Str::uuid(),
            'wallet_account_id' => $walletAccountId,
            'actor_guard' => $actorGuard,
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'action' => $action,
            'outcome' => $outcome->value,
            'target_type' => $targetType,
            'target_public_id' => $targetPublicId,
            'amount' => $amount,
            'currency_id' => $currencyId,
            'source_event_key' => $sourceEventKey,
            'idempotency_key' => $idempotencyKey,
            'correlation_id' => $correlationId ?? Str::uuid()->toString(),
            'before_status' => $beforeStatus,
            'after_status' => $afterStatus,
            'reason_code' => $reasonCode,
            'failure_code' => $failureCode,
            'evidence' => $this->redact($evidence),
            'occurred_at' => now(),
        ]);
    }

    /**
     * Strip sensitive keys from an evidence array (single level).
     */
    private function redact(?array $payload): ?array
    {
        if ($payload === null) {
            return null;
        }

        foreach ($payload as $key => $value) {
            if (in_array((string) $key, self::SENSITIVE_KEYS, true)) {
                unset($payload[$key]);

                continue;
            }
            if (is_array($value)) {
                $payload[$key] = $this->redact($value);
            }
        }

        return $payload;
    }
}
