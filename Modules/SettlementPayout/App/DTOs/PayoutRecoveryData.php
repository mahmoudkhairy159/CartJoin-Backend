<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\DTOs;

final readonly class PayoutRecoveryData
{
    public function __construct(
        public int $tenantId,
        public int $payoutId,
        public int $vendorPayoutAccountId,
        public string $reason,
        public bool $transferConfirmedAbsent,
        public string $idempotencyKey,
        public ?int $actorId,
        public ?string $actorType,
    ) {}
}
