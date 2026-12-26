<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\GiftCard\App\DTOs\GiftCardReservationResult;
use Modules\GiftCard\App\DTOs\GiftCardValidationResult;
use Modules\GiftCard\App\DTOs\IssueGiftCardData;
use Modules\GiftCard\App\Models\GiftCard;
use Modules\TenantAdmin\App\Models\TenantAdmin;

interface GiftCardServiceInterface
{
    public function listOwned(int $tenantId, int $userId, int $perPage = 15): LengthAwarePaginator;

    public function showOwned(int $tenantId, int $userId, string $publicId): GiftCard;

    public function issueCompensatory(int $tenantId, IssueGiftCardData $data): GiftCard;

    public function activatePurchased(int $tenantId, string $sourceEventKey): GiftCard;

    public function claim(int $tenantId, int $userId, string $rawCode): GiftCard;

    public function validate(int $tenantId, string $currencyCode, string $rawCode): GiftCardValidationResult;

    public function reserve(int $tenantId, int $currencyId, string $payableTotal, array $applications, string $idempotencyKey, ?int $cartId = null, ?int $orderId = null, ?int $userId = null): GiftCardReservationResult;

    public function consume(int $tenantId, int $reservationId, string $sourceEventKey): void;

    public function release(int $tenantId, int $reservationId, string $sourceEventKey): void;

    public function consumeOrder(int $tenantId, int $orderId, string $sourceEventKey, ?string $expectedAmount = null): void;

    public function releaseOrder(int $tenantId, int $orderId, string $sourceEventKey): void;

    public function restore(int $tenantId, int $redemptionId, string $amount, string $sourceEventKey): void;

    public function restoreRefund(int $tenantId, int $orderId, int $refundId, string $amount): void;

    public function listForTenant(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function showForTenant(int $tenantId, string $publicId): GiftCard;

    public function staffResultForTenant(int $tenantId, GiftCard $card): GiftCard;

    public function suspend(int $tenantId, string $publicId, ?TenantAdmin $actor = null, ?string $reason = null): GiftCard;

    public function resume(int $tenantId, string $publicId, ?TenantAdmin $actor = null, ?string $reason = null): GiftCard;

    public function cancel(int $tenantId, string $publicId, ?TenantAdmin $actor = null, ?string $reason = null): GiftCard;

    public function adjust(int $tenantId, string $publicId, string $amount, string $reason, string $idempotencyKey, ?TenantAdmin $actor = null): GiftCard;

    public function liability(int $tenantId): array;

    public function reconciliation(int $tenantId): array;

    public function platformOverview(?int $tenantId, int $perPage): array;

    public function platformReconciliation(?int $tenantId = null): array;

    public function securityAlerts(): array;

    public function requestExport(int $tenantId, int $actorId): string;
}
