<?php

declare(strict_types=1);

namespace Modules\Cart\App\Contracts;

use DateTimeInterface;
use Modules\Cart\App\Models\Cart;
use Modules\Cart\App\Models\GuestShoppingSession;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Models\Order;
use Modules\User\App\Models\User;

interface GuestShoppingRepositoryInterface
{
    public function startSession(int $tenantId, int $userId, string $tokenHash, DateTimeInterface $expiresAt): GuestShoppingSession;

    public function lockGuest(GuestShoppingSession $session): User;

    public function recordContact(User $guest, string $name, string $phone, ?string $email): void;

    public function promoteGuest(User $guest, array $account): void;

    public function guestOrder(int $tenantId, string $number): ?Order;

    public function shipmentStatuses(int $tenantId, int $orderId): array;

    public function resolve(string $token, int $tenantId): ?GuestShoppingSession;

    public function lockSession(int $id, int $tenantId): GuestShoppingSession;

    public function registeredBuyer(string $phone): ?User;

    public function buyerCanAccessStore(int $tenantId, int $buyerId): bool;

    public function purchase(int $tenantId, int $guestId, ?int $invoiceId, bool $lock = false): ?Invoice;

    public function transferPurchase(Invoice $invoice, int $tenantId, int $guestId, int $buyerId): void;

    public function hasOtherPurchases(int $tenantId, int $guestId, int $invoiceId): bool;

    public function cart(int $tenantId, int $buyerId): ?Cart;

    public function revoke(int $tenantId, int $guestId): void;
}
