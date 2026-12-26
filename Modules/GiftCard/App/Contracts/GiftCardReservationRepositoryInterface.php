<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\GiftCard\App\Models\GiftCard;
use Modules\GiftCard\App\Models\GiftCardReservation;

interface GiftCardReservationRepositoryInterface
{
    public function queryForTenant(int $tenantId): Builder;

    public function lockOperation(int $tenantId, string $key): ?object;

    public function createOperation(int $tenantId, string $key, string $fingerprint): int;

    public function createHold(int $tenantId, array $attributes): GiftCardReservation;

    public function updateHold(GiftCardReservation $hold, array $changes): void;

    public function attachLegacyOperation(int $tenantId, array $holdIds, int $operationId): void;

    public function activeForOrder(int $tenantId, int $orderId, bool $cardOrder = false): Collection;

    public function competingHolds(GiftCard $card, int $userId): bool;

    public function lockedAmounts(GiftCard $card): Collection;

    public function hasActiveHold(GiftCard $card): bool;

    public function activeAmount(GiftCard $card): string;
}
