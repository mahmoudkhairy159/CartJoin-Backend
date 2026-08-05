<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\DTOs;

/**
 * Input to settlement approval. The payout account must belong to the same
 * tenant/vendor scope; the actor morph and optional note form the audit trail.
 * The idempotency key makes concurrent/repeated approvals collapse to one
 * payout (REQ-058-011).
 */
final readonly class SettlementApprovalData
{
    public function __construct(
        public int $tenantId,
        public int $settlementId,
        public int $vendorPayoutAccountId,
        public ?int $actorId,
        public ?string $actorType,
        public ?string $note,
        public string $idempotencyKey,
    ) {}
}
