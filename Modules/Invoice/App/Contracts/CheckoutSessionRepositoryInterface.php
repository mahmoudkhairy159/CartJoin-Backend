<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Contracts;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Collection;
use Modules\Cart\App\Models\Cart;
use Modules\Cart\App\Models\GuestShoppingSession;
use Modules\Invoice\App\Models\CheckoutSession;
use Modules\Invoice\App\Models\Invoice;

interface CheckoutSessionRepositoryInterface
{
    public const START = 1;

    public const CONFIRM = 2;

    public const REPEAT = 3;

    public function transaction(callable $write): mixed;

    public function authorize(int $tenantId, int $buyerId, ?GuestShoppingSession $guest, bool $write = false): void;

    /** @return Collection<int, CheckoutSession> */
    public function history(int $tenantId, int $buyerId, ?string $publicId): Collection;

    public function lockByCycle(int $tenantId, int $buyerId, string $cycle): ?CheckoutSession;

    public function lockById(int $tenantId, int $buyerId, string $publicId, bool $confirmed = false): CheckoutSession;

    public function cart(int $tenantId, int $buyerId, bool $lock = false): ?Cart;

    public function invoice(CheckoutSession $checkout, bool $lock = false): Invoice;

    public function binding(int $tenantId, int $buyerId, int $operation, string $key, string $fingerprint): ?CheckoutSession;

    public function remember(CheckoutSession $checkout, int $operation, string $key, string $fingerprint): void;

    public function openSession(Cart $cart, string $publicId, DateTimeInterface $expiresAt): CheckoutSession;

    public function recordVersion(CheckoutSession $session, int $version): void;

    public function linkConfirmation(CheckoutSession $session, Invoice $invoice, string $hash): void;

    public function repeatOrders(Invoice $invoice): Collection;
}
