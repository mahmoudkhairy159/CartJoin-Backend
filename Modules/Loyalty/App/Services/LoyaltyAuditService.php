<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Services;

use Illuminate\Support\Str;
use Modules\Loyalty\App\Contracts\LoyaltyOperationsRepositoryInterface;
use Modules\Loyalty\App\Models\LoyaltyAuditEvent;

/**
 * Append-only privileged audit recording for loyalty workflows (adjustments,
 * exports, status changes, policy edits). Durable while the shared AuditLog
 * module remains scaffold-only; domain events are also emitted for future
 * shared AuditLog consumption.
 */
final class LoyaltyAuditService
{
    public function __construct(
        private readonly LoyaltyOperationsRepositoryInterface $operations,
    ) {}

    /**
     * @param  array<string,mixed>|null  $before
     * @param  array<string,mixed>|null  $after
     */
    public function record(
        int $tenantId,
        string $action,
        string $targetType,
        ?string $targetPublicId,
        ?string $actorGuard = null,
        ?string $actorType = null,
        ?int $actorId = null,
        ?string $correlationId = null,
        ?string $reason = null,
        ?array $before = null,
        ?array $after = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): LoyaltyAuditEvent {
        return $this->operations->createAuditEvent([
            'tenant_id' => $tenantId,
            'public_id' => (string) Str::uuid(),
            'actor_guard' => $actorGuard,
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'action' => $action,
            'target_type' => $targetType,
            'target_public_id' => $targetPublicId,
            'correlation_id' => $correlationId ?? Str::uuid()->toString(),
            'reason' => $reason === null ? null : Str::limit($reason, 255, ''),
            'before' => $this->redact($before),
            'after' => $this->redact($after),
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent,
            'occurred_at' => now(),
        ]);
    }

    /**
     * Strip sensitive keys from before/after metadata before persistence.
     */
    private function redact(?array $data): ?array
    {
        if ($data === null) {
            return null;
        }
        $sensitive = ['password', 'token', 'secret', 'code_digest', 'pin'];
        foreach ($data as $key => $value) {
            if (in_array(strtolower((string) $key), $sensitive, true)) {
                $data[$key] = '[redacted]';
            }
        }

        return $data;
    }
}
