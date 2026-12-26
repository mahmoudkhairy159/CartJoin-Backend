<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Repositories;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\GiftCard\App\Contracts\GiftCardReservationRepositoryInterface;
use Modules\GiftCard\App\Enums\GiftCardReservationStatus;
use Modules\GiftCard\App\Models\GiftCard;
use Modules\GiftCard\App\Models\GiftCardReservation;
use Modules\GiftCard\App\Repositories\Concerns\TenantScopedRepository;
use Modules\Order\App\Models\Order;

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
        $record = new GiftCardReservation(['tenant_id' => $tenantId] + $attributes);
        $this->persist($record);

        return $record;
    }

    public function updateHold(GiftCardReservation $hold, array $changes): void
    {
        $this->persist($hold->fill($changes));
    }

    public function attachLegacyOperation(int $tenantId, array $holdIds, int $operationId): void
    {
        $this->queryForTenant($tenantId)->whereIn('id', $holdIds)->update(['reservation_operation_id' => $operationId]);
    }

    public function activeForOrder(int $tenantId, int $orderId, bool $cardOrder = false): Collection
    {
        return $this->queryForTenant($tenantId)->where('order_id', $orderId)
            ->where('status', GiftCardReservationStatus::ACTIVE->value)
            ->when($cardOrder, fn ($query) => $query->orderBy('gift_card_id'))->orderBy('id')->get();
    }

    public function competingHolds(GiftCard $card, int $userId): bool
    {
        $holds = $this->queryForTenant((int) $card->tenant_id)->where('gift_card_id', $card->id)
            ->where('status', GiftCardReservationStatus::ACTIVE->value)->lockForUpdate()->pluck('order_id');

        return $holds->contains(null) || ($holds->isNotEmpty()
            && Order::query()->where('tenant_id', $card->tenant_id)->whereIn('id', $holds)
                ->where('user_id', $userId)->count() !== $holds->unique()->count());
    }

    public function lockedAmounts(GiftCard $card): Collection
    {
        return $this->queryForTenant((int) $card->tenant_id)->where('gift_card_id', $card->id)
            ->where('status', GiftCardReservationStatus::ACTIVE->value)->orderBy('id')->lockForUpdate()->pluck('amount');
    }

    public function hasActiveHold(GiftCard $card): bool
    {
        return $this->queryForTenant((int) $card->tenant_id)->where('gift_card_id', $card->id)
            ->where('status', GiftCardReservationStatus::ACTIVE->value)->exists();
    }

    public function activeAmount(GiftCard $card): string
    {
        return (string) $this->queryForTenant((int) $card->tenant_id)->where('gift_card_id', $card->id)
            ->where('status', GiftCardReservationStatus::ACTIVE->value)->sum('amount');
    }
}
