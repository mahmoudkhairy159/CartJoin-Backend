<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Order\App\Models\Order;
use Modules\Refund\App\Models\Refund;

interface GiftCardPurchaseInterface
{
    public function offers(int $tenantId, bool $manage = false): array;

    public function offerPage(int $tenantId, int $perPage): LengthAwarePaginator;

    public function saveOffer(int $tenantId, array $data, ?string $publicId, int $actorId): array;

    public function orders(int $tenantId, ?int $userId, int $perPage): array;

    public function show(int $tenantId, ?int $userId, string $publicId): array;

    public function purchase(int $tenantId, int $userId, array $data): array;

    public function paymentOpen(int $tenantId, int $invoiceId): bool;

    public function authorizePurchaseRefund(Order $order, string $amount, bool $walletDestination): void;

    public function authorizeRefundRetry(Order $order, Refund $verifiedFailure): void;

    public function reportChargeback(int $tenantId, string $publicId, int $actorId, string $evidenceReference, string $reason): array;

    public function decideChargeback(int $tenantId, string $publicId, int $actorId, string $decision, string $reason): array;
}
