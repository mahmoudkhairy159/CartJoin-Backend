<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Contracts;

use Illuminate\Support\Collection;
use Modules\GiftCard\App\DTOs\GiftCardReservationResult;

interface GiftCardCheckoutInterface
{
    public function applyToCart(int $tenantId, int $userId, int $cartId, int $currencyId, string $rawCode, ?string $requestedAmount = null): array;

    public function applyOwnedToCart(int $tenantId, int $userId, int $cartId, int $currencyId, string $publicId, ?string $requestedAmount = null): array;

    public function previewCart(int $tenantId, int $userId, int $cartId, int $currencyId, string $payableTotal): array;

    public function removeFromCart(int $tenantId, int $userId, int $cartId, int $applicationId): void;

    public function clearCartApplications(int $tenantId, int $cartId): void;

    public function cartApplications(int $tenantId, int $cartId): Collection;

    public function reserve(int $tenantId, int $currencyId, string $payableTotal, array $applications, string $idempotencyKey, ?int $cartId = null, ?int $orderId = null, ?int $userId = null): GiftCardReservationResult;
}
