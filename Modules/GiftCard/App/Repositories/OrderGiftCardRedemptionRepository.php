<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Repositories;

use Illuminate\Support\Collection;
use Modules\GiftCard\App\Contracts\OrderGiftCardRedemptionRepositoryInterface;
use Modules\GiftCard\App\Models\GiftCardRefundAllocation;
use Modules\GiftCard\App\Models\GiftCardReservation;
use Modules\GiftCard\App\Models\OrderGiftCardRedemption;
use Modules\GiftCard\App\Repositories\Concerns\TenantScopedRepository;
use Modules\Refund\App\Models\Refund;

final class OrderGiftCardRedemptionRepository extends TenantScopedRepository implements OrderGiftCardRedemptionRepositoryInterface
{
    public function model(): string
    {
        return OrderGiftCardRedemption::class;
    }

    public function recordCapture(GiftCardReservation $hold, int $transactionId): OrderGiftCardRedemption
    {
        $redemption = new OrderGiftCardRedemption([
            'tenant_id' => $hold->tenant_id, 'gift_card_transaction_id' => $transactionId,
            'order_id' => $hold->order_id, 'gift_card_id' => $hold->gift_card_id, 'currency_id' => $hold->currency_id,
            'amount_used' => $hold->amount, 'restored_amount' => '0.00', 'allocation_metadata' => [],
        ]);
        $this->persist($redemption);

        return $redemption;
    }

    public function captureForHold(GiftCardReservation $hold, int $transactionId): ?OrderGiftCardRedemption
    {
        return $this->queryForTenant((int) $hold->tenant_id)->where('gift_card_transaction_id', $transactionId)
            ->where('gift_card_id', $hold->gift_card_id)->where('order_id', $hold->order_id)
            ->where('currency_id', $hold->currency_id)->where('amount_used', $hold->amount)->first();
    }

    public function updateRestoredAmount(OrderGiftCardRedemption $redemption, string $amount): void
    {
        $this->persist($redemption->fill(['restored_amount' => $amount]));
    }

    public function lockRefund(int $tenantId, int $orderId, int $refundId): Refund
    {
        return Refund::query()->where('tenant_id', $tenantId)->where('order_id', $orderId)
            ->whereKey($refundId)->lockForUpdate()->firstOrFail();
    }

    public function lockAllocations(int $tenantId, int $refundId): Collection
    {
        return GiftCardRefundAllocation::query()->where('tenant_id', $tenantId)->where('refund_id', $refundId)
            ->lockForUpdate()->get();
    }

    public function recordAllocation(int $tenantId, array $attributes): void
    {
        $this->persist(new GiftCardRefundAllocation(['tenant_id' => $tenantId] + $attributes));
    }
}
