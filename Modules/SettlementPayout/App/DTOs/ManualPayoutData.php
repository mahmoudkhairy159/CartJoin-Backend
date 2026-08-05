<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\DTOs;

/**
 * Input to manual payout completion. Provider, transfer reference, and
 * transfer timestamp are mandatory; proof reference and note are optional
 * (REQ-058-014). The reference is unique per tenant/provider scope.
 */
final readonly class ManualPayoutData
{
    public function __construct(
        public int $tenantId,
        public int $payoutId,
        public string $provider,
        public string $transferReference,
        public string $transferredAt,   // ISO-8601
        public ?string $proofReference,
        public ?string $note,
        public ?int $actorId,
        public ?string $actorType,
        public string $idempotencyKey,
    ) {}
}
