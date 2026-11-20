<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\DTOs;

use Modules\SettlementPayout\App\Enums\PayoutEvidenceOutcome;

final readonly class PayoutEvidenceData
{
    public function __construct(
        public int $tenantId,
        public int $payoutId,
        public PayoutEvidenceOutcome $outcome,
        public string $evidenceReference,
        public string $bankAccountReference,
        public ?string $bankTransactionId,
        public ?string $amount,
        public ?int $currencyId,
        public ?string $destinationReference,
        public ?string $transferredAt,
        public int $actorId,
        public string $actorType,
        public string $idempotencyKey,
    ) {}
}
