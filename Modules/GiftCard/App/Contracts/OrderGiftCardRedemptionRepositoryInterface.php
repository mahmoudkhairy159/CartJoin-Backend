<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\GiftCard\App\Models\GiftCardReservation;
use Modules\GiftCard\App\Models\OrderGiftCardRedemption;
use Modules\Refund\App\Models\Refund;

interface OrderGiftCardRedemptionRepositoryInterface
{
    public function queryForTenant(int $tenantId): Builder;

    public function recordCapture(GiftCardReservation $hold, int $transactionId): OrderGiftCardRedemption;

    public function captureForHold(GiftCardReservation $hold, int $transactionId): ?OrderGiftCardRedemption;

    public function updateRestoredAmount(OrderGiftCardRedemption $redemption, string $amount): void;

    public function lockRefund(int $tenantId, int $orderId, int $refundId): Refund;

    public function lockAllocations(int $tenantId, int $refundId): Collection;

    public function recordAllocation(int $tenantId, array $attributes): void;
}
