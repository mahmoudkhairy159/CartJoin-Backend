<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Repositories;

use Illuminate\Support\Facades\DB;
use Modules\GiftCard\App\Contracts\GiftCardReservationRepositoryInterface;
use Modules\GiftCard\App\Models\GiftCardReservation;
use Modules\GiftCard\App\Repositories\Concerns\TenantScopedRepository;

final class GiftCardReservationRepository extends TenantScopedRepository implements GiftCardReservationRepositoryInterface
{
    public function model(): string
    {
        return GiftCardReservation::class;
    }

    public function lockOperation(int $tenantId, string $key): ?object
    {
        return DB::table('gift_card_reservation_operations')->where('tenant_id', $tenantId)
            ->where('idempotency_key', $key)->lockForUpdate()->first();
    }

    public function createOperation(int $tenantId, string $key, string $fingerprint): int
    {
        return DB::table('gift_card_reservation_operations')->insertGetId([
            'tenant_id' => $tenantId, 'idempotency_key' => $key, 'fingerprint' => $fingerprint,
        ]);
    }

    public function createHold(int $tenantId, array $attributes): GiftCardReservation
    {
        return $this->model->newQuery()->create(['tenant_id' => $tenantId] + $attributes);
    }
}
