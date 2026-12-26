<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\ShippingProvider\App\Contracts\BostaRemittanceRepositoryInterface;
use Modules\ShippingProvider\App\Enums\BostaBookingStatus;
use Modules\ShippingProvider\App\Enums\BostaRemittanceStatus;
use Modules\ShippingProvider\App\Models\BostaBooking;
use Modules\ShippingProvider\App\Models\BostaRemittanceLine;
use Modules\ShippingProvider\App\Models\BostaStatementAllocation;
use Prettus\Repository\Eloquent\BaseRepository;
use RuntimeException;
use stdClass;

final class BostaRemittanceRepository extends BaseRepository implements BostaRemittanceRepositoryInterface
{
    public function model(): string
    {
        return BostaRemittanceLine::class;
    }

    public function list(int $tenantId, int $perPage, ?int $lineId = null): LengthAwarePaginator
    {
        return BostaRemittanceLine::where('tenant_id', $tenantId)
            ->when($lineId !== null, fn ($query) => $query->whereKey($lineId))
            ->latest('id')->paginate(min(100, max(1, $perPage)));
    }

    public function bindingExists(int $tenantId, int $bindingId, bool $lock = false): bool
    {
        return DB::table('tenant_shipping_providers')->where('tenant_id', $tenantId)->where('id', $bindingId)
            ->whereIn('provider_id', DB::table('shipping_providers')->select('id')->where('code', 'bosta'))
            ->when($lock, fn (Builder $query) => $query->lockForUpdate())->first(['id']) !== null;
    }

    public function bindings(int $tenantId): array
    {
        return $this->bindingQuery($tenantId)->orderBy('binding.id')->get(['binding.id', 'binding.is_active'])
            ->map(fn (stdClass $binding) => ['id' => (int) $binding->id, 'active' => (bool) $binding->is_active])->all();
    }

    private function bindingQuery(int $tenantId): Builder
    {
        return DB::table('tenant_shipping_providers as binding')
            ->join('shipping_providers as provider', 'provider.id', '=', 'binding.provider_id')
            ->where('binding.tenant_id', $tenantId)->where('provider.code', 'bosta');
    }

    public function lockedLine(int $tenantId, int $id): BostaRemittanceLine
    {
        return BostaRemittanceLine::where('tenant_id', $tenantId)->whereKey($id)->lockForUpdate()->firstOrFail();
    }

    public function bySource(int $tenantId, int $bindingId, array $row): ?BostaRemittanceLine
    {
        return BostaRemittanceLine::where('tenant_id', $tenantId)->where('binding_id', $bindingId)
            ->where('transfer_reference', $row['transfer_reference'])->where('tracking_number', $row['tracking_number'])
            ->lockForUpdate()->first();
    }

    /** @return Collection<int, BostaBooking> */
    public function bookings(BostaRemittanceLine $line): Collection
    {
        return $this->bookingsForTracking((int) $line->tenant_id, (int) $line->binding_id, $line->tracking_number);
    }

    /** @return Collection<int, BostaBooking> */
    public function bookingsForTracking(int $tenantId, int $bindingId, string $tracking): Collection
    {
        return BostaBooking::where('tenant_id', $tenantId)->where('binding_id', $bindingId)
            ->where('tracking_number', $tracking)->where('status', BostaBookingStatus::BOOKED)
            ->where('is_test', 0)
            ->whereNotNull('delivery_id')->limit(2)->get();
    }

    public function lockTenant(int $tenantId): void
    {
        if (! DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first()) {
            throw new ModelNotFoundException;
        }
    }

    public function saveLine(BostaRemittanceLine $line): BostaRemittanceLine
    {
        if (! $line->save()) {
            throw new RuntimeException('Bosta remittance line could not be saved.');
        }

        return $line;
    }

    public function existingMatch(int $tenantId, int $bookingId): bool
    {
        return BostaRemittanceLine::where('tenant_id', $tenantId)->where('matched_booking_id', $bookingId)
            ->where('status', BostaRemittanceStatus::MATCHED)->exists();
    }

    public function existingStatementAllocation(int $tenantId, int $bindingId, int $bookingId): bool
    {
        return BostaStatementAllocation::where('tenant_id', $tenantId)->where('binding_id', $bindingId)
            ->where('booking_id', $bookingId)->exists();
    }
}
