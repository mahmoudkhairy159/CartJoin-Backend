<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\ShippingProvider\App\Enums\BostaBookingStatus;
use Modules\ShippingProvider\App\Models\BostaBooking;
use Modules\ShippingProvider\App\Models\ShippingProvider;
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

    public function binding(int $tenantId, ?int $bindingId = null, bool $lock = false): TenantShippingProvider
    {
        return TenantShippingProvider::query()->where('tenant_id', $tenantId)->where('is_active', 1)
            ->whereHas('provider', fn (Builder $provider) => $provider->where('code', 'bosta')->where('status', 1))
            ->when($bindingId !== null, fn (Builder $query) => $query->whereKey($bindingId))
            ->when($lock, fn (Builder $query) => $query->lockForUpdate())->firstOrFail();
    }

    public function lockActiveProvider(int $providerId): void
    {
        ShippingProvider::query()->whereKey($providerId)->where('code', 'bosta')->where('status', 1)
            ->lockForUpdate()->firstOrFail();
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

    public function latestDeliveryObservation(BostaBooking $booking): ?object
    {
        return DB::table('bosta_booking_observations')->where('tenant_id', $booking->tenant_id)
            ->where('bosta_booking_id', $booking->id)->where('carrier_state', 45)
            ->latest('occurred_at')->latest('id')->first();
    }

    public function recordVerifiedCollection(BostaBooking $booking, string $key, string $amount): void
    {
        DB::table('bosta_booking_observations')->where('tenant_id', $booking->tenant_id)
            ->where('bosta_booking_id', $booking->id)->where('event_key', $key)
            ->update(['cod_collected' => $amount, 'updated_at' => now()]);
    }

    public function work(array $eligibleTenants, bool $testMode): Builder
    {
        return BostaBooking::query()->where(function (Builder $query) use ($eligibleTenants, $testMode): void {
            $query->where(fn (Builder $stalled) => $stalled->where('status', BostaBookingStatus::SUBMITTING)
                ->where('updated_at', '<', now()->subMinutes(5)))
                ->orWhere(function (Builder $enabled) use ($eligibleTenants, $testMode): void {
                    $enabled->whereIn('tenant_id', $eligibleTenants)->where('is_test', (int) $testMode)
                        ->where(function (Builder $work): void {
                            $work->where('status', BostaBookingStatus::QUEUED)
                                ->orWhere(fn (Builder $booked) => $booked->where('status', BostaBookingStatus::BOOKED)
                                    ->whereNull('label_path')->where('label_attempts', '<', 5)
                                    ->where(fn (Builder $due) => $due->whereNull('label_attempted_at')
                                        ->orWhere('label_attempted_at', '<', now()->subMinutes(5))));
                        });
                });
        });
    }
}
