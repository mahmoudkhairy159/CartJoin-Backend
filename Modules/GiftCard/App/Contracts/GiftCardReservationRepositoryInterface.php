<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Modules\GiftCard\App\Models\GiftCardReservation;

interface GiftCardReservationRepositoryInterface
{
    public function queryForTenant(int $tenantId): Builder;

    public function lockOperation(int $tenantId, string $key): ?object;

    public function createOperation(int $tenantId, string $key, string $fingerprint): int;

    public function createHold(int $tenantId, array $attributes): GiftCardReservation;
}
