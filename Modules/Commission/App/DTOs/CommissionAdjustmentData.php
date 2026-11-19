<?php

declare(strict_types=1);

namespace Modules\Commission\App\DTOs;

use Modules\Commission\App\Enums\CommissionAdjustmentType;

/**
 * Input for a manual commission adjustment.
 */
final readonly class CommissionAdjustmentData
{
    /**
     * @param  array<string, mixed>|null  $metadata
     */
    public function __construct(
        public int $tenantId,
        public int $vendorId,
        public int $currencyId,
        public string $amount,
        public CommissionAdjustmentType $type,
        public string $idempotencyKey,
        public ?string $reason = null,
        public ?int $orderId = null,
        public ?int $orderItemId = null,
        public ?int $orderItemCommissionId = null,
        public ?array $metadata = null,
        public ?int $actorId = null,
        public ?string $actorType = null,
        public ?int $sourceSettlementId = null,
    ) {}
}
