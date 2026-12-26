<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Repositories;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Inventory\App\Contracts\InventoryReservationRepositoryInterface;
use Modules\Inventory\App\Enums\InventoryReleaseBlockReason;
use Modules\Inventory\App\Enums\InventoryReservationStatus;
use Modules\Inventory\App\Models\InventoryBalance;
use Modules\Inventory\App\Models\InventoryReservation;

final class InventoryReservationRepository extends CustomBaseRepository implements InventoryReservationRepositoryInterface
{
    public function model(): string
    {
        return InventoryReservation::class;
    }

    public function activeForUpdate(int $tenantId, int $variantId, Model $reference): ?InventoryReservation
    {
        return InventoryReservation::query()->where('tenant_id', $tenantId)
            ->where('referenceable_type', $reference->getMorphClass())
            ->where('referenceable_id', $reference->getKey())
            ->where('variant_id', $variantId)
            ->where('status', InventoryReservationStatus::ACTIVE)
            ->lockForUpdate()->first();
    }

    public function createHold(InventoryBalance $balance, Model $reference, int $quantity, DateTimeInterface $expiresAt): InventoryReservation
    {
        return $this->requireStored(InventoryReservation::create([
            'tenant_id' => $balance->tenant_id,
            'variant_id' => $balance->variant_id,
            'location_id' => $balance->location_id,
            'referenceable_type' => $reference->getMorphClass(),
            'referenceable_id' => $reference->getKey(),
            'quantity' => $quantity,
            'status' => InventoryReservationStatus::ACTIVE,
            'expires_at' => $expiresAt,
        ]));
    }

    public function referenceForRelease(int $id, ?int $tenantId): InventoryReservation
    {
        $query = InventoryReservation::query();
        if ($tenantId === null) {
            // The numeric overload has no tenant of its own. Require the caller's scope.
            $query = $this->applyTenantPredicate($query);
        } else {
            $query->where('tenant_id', $tenantId);
        }

        return $query->findOrFail($id);
    }

    public function lockForTenant(int $tenantId, int $id): InventoryReservation
    {
        return InventoryReservation::query()->where('tenant_id', $tenantId)
            ->lockForUpdate()->findOrFail($id);
    }

    public function blockRelease(InventoryReservation $reservation, InventoryReleaseBlockReason $reason): void
    {
        if (! $reservation->forceFill([
            'release_blocked_at' => $reservation->release_blocked_at ?? now(),
            'release_blocked_reason' => $reason,
        ])->save()) {
            throw new \RuntimeException('Reservation release block was not persisted.');
        }
    }

    public function setStatus(InventoryReservation $reservation, InventoryReservationStatus $status): void
    {
        $this->updateStoredModel($reservation, ['status' => $status]);
    }

    private function compensations(InventoryReservation $reservation): Builder
    {
        return DB::table('inventory_reservation_compensations')
            ->where('tenant_id', $reservation->tenant_id)
            ->where('reservation_id', $reservation->id);
    }

    public function compensationForOperation(InventoryReservation $reservation, string $operationKey): ?int
    {
        $quantity = $this->compensations($reservation)->where('operation_key', $operationKey)->value('quantity');

        return $quantity === null ? null : (int) $quantity;
    }

    public function compensatedQuantity(InventoryReservation $reservation): int
    {
        return (int) $this->compensations($reservation)->sum('quantity');
    }

    public function recordCompensation(InventoryReservation $reservation, string $operationKey, int $quantity): void
    {
        DB::table('inventory_reservation_compensations')->insert([
            'tenant_id' => $reservation->tenant_id,
            'reservation_id' => $reservation->id,
            'operation_key' => $operationKey,
            'quantity' => $quantity,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** @return LazyCollection<int, InventoryReservation> */
    public function expiredHolds(DateTimeInterface $until): LazyCollection
    {
        return $this->applyTenantPredicate(InventoryReservation::query())
            ->where('status', InventoryReservationStatus::ACTIVE)
            ->where('expires_at', '<=', $until)
            ->select(['id', 'tenant_id'])
            ->lazyById(200);
    }
}
