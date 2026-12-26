<?php

declare(strict_types=1);

namespace Modules\Commission\App\DTOs;

use Illuminate\Contracts\Auth\Authenticatable;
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

    public static function fromValidated(int $tenantId, array $validated, Authenticatable $actor): self
    {
        return new self(
            tenantId: $tenantId,
            vendorId: (int) $validated['vendor_id'],
            currencyId: (int) $validated['currency_id'],
            amount: $validated['amount'],
            type: CommissionAdjustmentType::from((int) $validated['type']),
            idempotencyKey: $validated['idempotency_key'] ?? $validated['metadata']['idempotency_key'],
            reason: $validated['reason'],
            orderId: isset($validated['order_id']) ? (int) $validated['order_id'] : null,
            orderItemId: isset($validated['order_item_id']) ? (int) $validated['order_item_id'] : null,
            orderItemCommissionId: isset($validated['order_item_commission_id']) ? (int) $validated['order_item_commission_id'] : null,
            metadata: $validated['metadata'] ?? null,
            actorId: (int) $actor->getAuthIdentifier(),
            actorType: $actor::class,
        );
    }
}
