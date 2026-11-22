<?php

declare(strict_types=1);

namespace Modules\Cart\App\Contracts;

use Modules\Cart\App\Models\GuestShoppingSession;

interface GuestShoppingServiceInterface
{
    public function start(int $tenantId): array;

    public function resolve(string $token, int $tenantId): GuestShoppingSession;

    public function prepareCheckout(GuestShoppingSession $session, array $data): void;

    public function requestClaim(GuestShoppingSession $session, ?int $invoiceId = null): void;

    public function requestTrackingCode(int $tenantId, string $orderNumber, string $phone): void;

    public function trackOrder(int $tenantId, string $orderNumber, string $phone, string $code): array;

    public function claim(GuestShoppingSession $session, array $data): array;

    public function merge(string $token, int $tenantId, int $buyerId): void;
}
