<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\ShippingProvider\App\Enums\BostaBookingStatus;
use Modules\ShippingProvider\App\Models\BostaBooking;
use Modules\ShippingProvider\App\Models\TenantShippingProvider;

final class BostaBookingRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return BostaBooking::class;
    }

    public function booking(int $tenantId, int $shipmentId, bool $lock = false): ?BostaBooking
    {
        return BostaBooking::query()->where('tenant_id', $tenantId)->where('shipment_id', $shipmentId)
            ->when($lock, fn (Builder $query) => $query->lockForUpdate())->first();
    }

    public function byReference(string $reference): BostaBooking
    {
        return BostaBooking::query()->where('reference', $reference)->firstOrFail();
    }

    public function binding(int $tenantId, ?int $bindingId = null): TenantShippingProvider
    {
        return TenantShippingProvider::query()->where('tenant_id', $tenantId)->where('is_active', 1)
            ->whereHas('provider', fn (Builder $provider) => $provider->where('code', 'bosta')->where('status', 1))
            ->when($bindingId !== null, fn (Builder $query) => $query->whereKey($bindingId))->firstOrFail();
    }

    public function storeObservation(BostaBooking $booking, string $key, array $data): bool
    {
        return DB::table('bosta_booking_observations')->insertOrIgnore([
            'tenant_id' => $booking->tenant_id,
            'bosta_booking_id' => $booking->id,
            'event_key' => $key,
            ...$data,
            'created_at' => now(),
            'updated_at' => now(),
        ]) === 1;
    }

    public function latestObservation(BostaBooking $booking): ?object
    {
        return DB::table('bosta_booking_observations')->where('tenant_id', $booking->tenant_id)
            ->where('bosta_booking_id', $booking->id)->latest('occurred_at')->latest('id')->first();
    }

    public function work(): Builder
    {
        return BostaBooking::query()->where(function (Builder $query): void {
            $query->where('status', BostaBookingStatus::QUEUED->value)
                ->orWhere(fn (Builder $stalled) => $stalled->where('status', BostaBookingStatus::SUBMITTING->value)
                    ->where('updated_at', '<', now()->subMinutes(5)))
                ->orWhere(fn (Builder $booked) => $booked->where('status', BostaBookingStatus::BOOKED->value)
                    ->whereNull('label_path')->where('label_attempts', '<', 5)
                    ->where(fn (Builder $due) => $due->whereNull('label_attempted_at')->orWhere('label_attempted_at', '<', now()->subMinutes(5))));
        });
    }
}
