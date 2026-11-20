<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\DTOs;

/**
 * Completion command. The authoritative transfer fields come from the independently
 * reviewed evidence for the active transfer cycle.
 */
final readonly class ManualPayoutData
{
    public function __construct(
        public int $tenantId,
        public int $payoutId,
        public ?string $note,
        public ?int $actorId,
        public ?string $actorType,
        public string $idempotencyKey,
    ) {}
}
