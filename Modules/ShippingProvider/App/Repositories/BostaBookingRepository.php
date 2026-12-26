<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Order\App\Models\Order;
use Modules\ShippingProvider\App\Contracts\BostaBookingRepositoryInterface;
use Modules\ShippingProvider\App\Enums\BostaBookingStatus;
use Modules\ShippingProvider\App\Models\BostaBooking;
use Modules\ShippingProvider\App\Models\ShippingProvider;
use Modules\ShippingProvider\App\Models\TenantShippingProvider;
use Modules\Shipping\App\Models\Shipment;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\Tenant\App\Models\Tenant;
use RuntimeException;

final class BostaBookingRepository extends CustomBaseRepository implements BostaBookingRepositoryInterface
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

    /** The outbound job carries only an internal booking ID until it opens the tenant context. */
    public function forJob(int $id): ?BostaBooking
    {
        return BostaBooking::query()->find($id);
    }

    public function activeTenant(int $tenantId): Tenant
    {
        return Tenant::query()->findOrFail($tenantId);
    }

    public function bookingActor(int $tenantId, int $actorId): ?TenantAdmin
    {
        return TenantAdmin::query()->where('tenant_id', $tenantId)->find($actorId);
    }

    public function singleOrderInvoice(Order $order): bool
    {
        $invoice = $order->invoice()->where('tenant_id', $order->tenant_id)->first();

        return $invoice && $invoice->orders()->where('tenant_id', $order->tenant_id)->count() === 1;
    }

    public function saveBooking(BostaBooking $booking, array $attributes): BostaBooking
    {
        if (! $booking->fill($attributes)->save()) {
            throw new RuntimeException('Bosta booking could not be saved.');
        }

        return $booking;
    }

    public function reloadBooking(BostaBooking $booking): BostaBooking
    {
        return BostaBooking::query()->where('tenant_id', $booking->tenant_id)->findOrFail($booking->id);
    }

    public function attachTracking(Shipment $shipment, string $tracking): void
    {
        if (! $shipment->update(['tracking_number' => $tracking, 'carrier' => 'Bosta'])) {
            throw new RuntimeException('Bosta shipment tracking could not be saved.');
        }
    }

    public function reviewStalledSubmission(BostaBooking $booking): void
    {
        $this->sameAttempt($booking)->where('status', BostaBookingStatus::SUBMITTING->value)
            ->where('updated_at', '<', now()->subMinutes(5))->update(['status' => BostaBookingStatus::REVIEW->value]);
    }

    public function failSubmission(BostaBooking $booking, bool $claimed): void
    {
        $this->sameAttempt($booking)
            ->where('status', $claimed ? BostaBookingStatus::SUBMITTING->value : BostaBookingStatus::QUEUED->value)
            ->update(['status' => $claimed ? BostaBookingStatus::REVIEW->value : BostaBookingStatus::FAILED->value]);
    }

    public function claimWaybill(BostaBooking $booking): bool
    {
        return $this->pendingWaybill($booking)->where('label_attempts', (int) $booking->label_attempts)
            ->where('label_attempts', '<', 5)
            ->where(fn (Builder $due) => $due->whereNull('label_attempted_at')->orWhere('label_attempted_at', '<', now()->subMinutes(5)))
            ->increment('label_attempts', 1, ['label_attempted_at' => now()]) === 1;
    }

    public function lockWaybillClaim(BostaBooking $booking): ?BostaBooking
    {
        return $this->pendingWaybill($booking)->where('label_attempts', (int) $booking->label_attempts + 1)
            ->lockForUpdate()->first();
    }

    private function pendingWaybill(BostaBooking $booking): Builder
    {
        return $this->sameAttempt($booking)->where('status', BostaBookingStatus::BOOKED->value)
            ->where('tracking_number', $booking->tracking_number)->whereNull('label_path');
    }

    private function sameAttempt(BostaBooking $booking): Builder
    {
        return BostaBooking::query()->where('tenant_id', $booking->tenant_id)->whereKey($booking->id)
            ->where('binding_id', $booking->binding_id)->where('reference', $booking->reference);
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

    public function recordVerifiedCollection(BostaBooking $booking, string $key, string $amount): void
    {
        DB::table('bosta_booking_observations')->where('tenant_id', $booking->tenant_id)
            ->where('bosta_booking_id', $booking->id)->where('event_key', $key)
            ->update(['cod_collected' => $amount, 'updated_at' => now()]);
    }

    public function work(array $eligibleTenants, bool $testMode): Collection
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
        })->orderBy('updated_at')->limit(50)->get();
    }
}
