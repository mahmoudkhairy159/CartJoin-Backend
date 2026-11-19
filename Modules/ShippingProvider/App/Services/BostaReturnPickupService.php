<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Order\App\Contracts\EffectiveShippingAddressInterface;
use Modules\Order\App\Repositories\OrderRepository;
use Modules\OrderReturn\App\Enums\ReturnStatus;
use Modules\OrderReturn\App\Models\ReturnRequest;
use Modules\ShippingProvider\App\Carriers\BostaClient;
use Modules\ShippingProvider\App\Contracts\BostaReturnPickupServiceInterface;
use Modules\ShippingProvider\App\Enums\BostaBookingStatus;
use Modules\ShippingProvider\App\Jobs\ProcessBostaReturnPickup;
use Modules\ShippingProvider\App\Models\BostaReturnPickup;
use Modules\ShippingProvider\App\Repositories\BostaBookingRepository;
use Modules\ShippingProvider\App\Repositories\BostaReturnPickupRepository;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Throwable;

final readonly class BostaReturnPickupService implements BostaReturnPickupServiceInterface
{
    public function __construct(
        private TenantContextInterface $context,
        private OrderRepository $orders,
        private EffectiveShippingAddressInterface $addresses,
        private BostaBookingRepository $bookings,
        private BostaReturnPickupRepository $pickups,
        private BostaClient $client,
    ) {}

    public function show(TenantAdmin $actor, int $returnId): array
    {
        $tenantId = $this->tenantId($actor);
        $return = ReturnRequest::where('tenant_id', $tenantId)->findOrFail($returnId);
        $pickup = $this->pickups->forReturn($tenantId, $returnId);
        $available = false;
        if ($this->enabled($tenantId) && $return->status === ReturnStatus::APPROVED && ! $return->shipments()->exists()) {
            $bookings = $this->pickups->outboundBookings($tenantId, (int) $return->order_id);
            $available = $bookings->count() === 1 && $this->pickups->observedOutboundDelivery($bookings->first());
        }

        return $pickup ? $this->payload($pickup) : ['available' => $available, 'status' => null];
    }

    public function queue(TenantAdmin $actor, int $returnId): array
    {
        $tenantId = $this->tenantId($actor);
        $pickup = DB::transaction(function () use ($actor, $returnId, $tenantId): BostaReturnPickup {
            $return = $this->lockReturn($tenantId, $returnId);
            if ($existing = $this->pickups->forReturn($tenantId, $returnId, lock: true)) {
                return $existing;
            }
            $this->assertReady($return);
            $outbound = $this->pickups->outboundBookings($tenantId, (int) $return->order_id);
            abort_unless($outbound->count() === 1 && $this->pickups->observedOutboundDelivery($outbound->first()),
                409, __('shippingprovider::bosta.reverse-unavailable'));
            $booking = $outbound->first();
            $this->credentials($tenantId, (int) $booking->binding_id);
            $pickup = BostaReturnPickup::create([
                'tenant_id' => $tenantId, 'return_id' => $returnId, 'order_id' => $return->order_id,
                'outbound_booking_id' => $booking->id, 'binding_id' => $booking->binding_id,
                'actor_id' => $actor->id, 'reference' => (string) Str::uuid(), 'status' => BostaBookingStatus::QUEUED,
            ]);
            DB::afterCommit(fn () => $this->dispatch($pickup));

            return $pickup;
        }, 3);

        return $this->payload($pickup);
    }

    public function process(int $tenantId, int $pickupId): void
    {
        $pickup = BostaReturnPickup::where('tenant_id', $tenantId)->whereKey($pickupId)->first();
        if (! $pickup || $this->context->id() !== $tenantId) {
            return;
        }
        if ($pickup->status === BostaBookingStatus::SUBMITTING && $pickup->updated_at->lte(now()->subMinutes(5))) {
            $this->markUncertain($pickup);

            return;
        }
        if ($pickup->status !== BostaBookingStatus::QUEUED || ! $this->enabled($tenantId)) {
            return;
        }

        try {
            $payload = DB::transaction(function () use ($pickup, $tenantId): ?array {
                $return = $this->lockReturn($tenantId, (int) $pickup->return_id);
                $work = $this->pickups->forReturn($tenantId, (int) $return->id, lock: true);
                if ($work?->status !== BostaBookingStatus::QUEUED) {
                    return null;
                }
                $actor = TenantAdmin::where('tenant_id', $tenantId)->find($work->actor_id);
                abort_unless($actor && $actor->is_active && ! $actor->blocked && $actor->deleted_by_user_at === null
                    && $actor->hasPermission('returns.update') && $actor->hasPermission('shipping-labels.create'), 403);
                $address = $this->assertReady($return);
                $outbound = $this->pickups->outboundBookings($tenantId, (int) $return->order_id);
                abort_unless($outbound->count() === 1 && (int) $outbound->first()->id === (int) $work->outbound_booking_id
                    && $this->pickups->observedOutboundDelivery($outbound->first()),
                    409, __('shippingprovider::bosta.reverse-unavailable'));
                $items = (int) $return->items()->sum('quantity_requested');
                abort_unless($items > 0, 409, __('shippingprovider::bosta.reverse-unavailable'));
                $work->update(['status' => BostaBookingStatus::SUBMITTING, 'submitted_at' => now()]);

                return [
                    'type' => 25, 'businessReference' => $work->reference, 'uniqueBusinessReference' => $work->reference,
                    'specs' => ['packageType' => 'Parcel', 'size' => $outbound->first()->parcel_size,
                        'packageDetails' => ['itemsCount' => $items]],
                    'allowToOpenPackage' => false,
                    'pickupAddress' => array_filter(['city' => $address['city'], 'districtId' => $outbound->first()->district_id,
                        'firstLine' => $address['address_line_1'], 'secondLine' => $address['address_line_2']]),
                    'receiver' => ['firstName' => $address['first_name'], 'lastName' => $address['last_name'], 'phone' => $address['phone']],
                ];
            }, 3);
            if ($payload === null) {
                return;
            }
            $credentials = $this->credentials($tenantId, (int) $pickup->binding_id);
            $delivery = $this->client->createDelivery($credentials['api_key'], $payload, '0.00');
            $this->attach($pickup, $delivery['_id'] ?? '', (string) ($delivery['trackingNumber'] ?? ''));
        } catch (Throwable $error) {
            $this->markUncertain($pickup);
            logger()->warning('Bosta customer return pickup requires review.', ['pickup_id' => $pickup->id, 'error_type' => $error::class]);
        }
    }

    public function receive(array $payload, string $secret): void
    {
        $pickup = $this->pickups->byReference($payload['businessReference']);
        $tenantId = (int) $pickup->tenant_id;
        $tenant = Tenant::withoutActiveScope()->findOrFail($tenantId);
        $this->context->run($tenant, Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK, function () use ($payload, $secret, $pickup, $tenantId): void {
            $credentials = $this->credentials($tenantId, (int) $pickup->binding_id);
            abort_unless(hash_equals($credentials['webhook_secret'], $secret), 401);
            $tracking = (string) $payload['trackingNumber'];
            $delivery = $this->client->delivery($credentials['api_key'], $tracking);
            $state = (int) $payload['state'];
            $occurred = CarbonImmutable::createFromTimestampMs($payload['timeStamp'], 'UTC');
            abort_unless(($delivery['_id'] ?? null) === $payload['_id']
                && ($delivery['businessReference'] ?? null) === $pickup->reference
                && (int) ($delivery['state']['code'] ?? 0) === $state, 409);
            abort_if($occurred->isFuture() || $occurred->lt($pickup->created_at), 422);
            DB::transaction(function () use ($pickup, $payload, $tracking, $state, $occurred, $tenantId, $secret): void {
                $this->lockReturn($tenantId, (int) $pickup->return_id);
                abort_unless(hash_equals($this->credentials($tenantId, (int) $pickup->binding_id)['webhook_secret'], $secret), 401);
                $work = $this->attach($pickup, $payload['_id'], $tracking);
                $eventKey = hash('sha256', $work->delivery_id.':'.$state.':'.$payload['timeStamp']);
                $this->pickups->retainObservation($work, $eventKey, $state,
                    isset($payload['exceptionCode']) ? (int) $payload['exceptionCode'] : null, $occurred);
            }, 3);
        });
    }

    public function reconcile(): void
    {
        foreach ($this->pickups->work() as $pickup) {
            if ($pickup->status === BostaBookingStatus::SUBMITTING || $this->enabled((int) $pickup->tenant_id)) {
                $this->dispatch($pickup);
            }
        }
    }

    private function attach(BostaReturnPickup $pickup, mixed $deliveryId, string $tracking): BostaReturnPickup
    {
        abort_unless(is_string($deliveryId) && strlen($deliveryId) <= 90 && $deliveryId !== ''
            && preg_match('/^[A-Za-z0-9_-]{1,90}$/D', $tracking), 409);

        return DB::transaction(function () use ($pickup, $deliveryId, $tracking): BostaReturnPickup {
            $tenantId = (int) $pickup->tenant_id;
            $return = $this->lockReturn($tenantId, (int) $pickup->return_id);
            $work = $this->pickups->forReturn($tenantId, (int) $return->id, lock: true);
            abort_unless($work && in_array($work->status,
                [BostaBookingStatus::SUBMITTING, BostaBookingStatus::REVIEW, BostaBookingStatus::BOOKED], true)
                && ($work->delivery_id === null || ($work->delivery_id === $deliveryId && $work->tracking_number === $tracking)), 409);
            $shipmentId = $work->return_shipment_id ?? $return->shipments()->create([
                'carrier' => 'Bosta', 'tracking_number' => $tracking,
            ])->id;
            $work->update(['delivery_id' => $deliveryId, 'tracking_number' => $tracking, 'return_shipment_id' => $shipmentId,
                'status' => BostaBookingStatus::BOOKED]);

            return $work;
        }, 3);
    }

    private function assertReady(ReturnRequest $return): array
    {
        $tenantId = (int) $return->tenant_id;
        $address = $this->addresses->forOrder($tenantId, (int) $return->order_id);
        abort_unless($this->enabled($tenantId) && $return->status === ReturnStatus::APPROVED
            && ! $return->shipments()->exists() && $address && strtoupper($address['country']) === 'EG'
            && mb_strlen($address['address_line_1']) > 5, 409, __('shippingprovider::bosta.reverse-unavailable'));

        return $address;
    }

    private function lockReturn(int $tenantId, int $returnId): ReturnRequest
    {
        $return = ReturnRequest::where('tenant_id', $tenantId)->findOrFail($returnId);
        $this->orders->lockedForMutation($tenantId, (int) $return->order_id);

        return ReturnRequest::where('tenant_id', $tenantId)->where('order_id', $return->order_id)
            ->whereKey($returnId)->lockForUpdate()->firstOrFail();
    }

    private function markUncertain(BostaReturnPickup $pickup): void
    {
        BostaReturnPickup::where('tenant_id', $pickup->tenant_id)->whereKey($pickup->id)
            ->whereIn('status', [BostaBookingStatus::QUEUED->value, BostaBookingStatus::SUBMITTING->value])
            ->update(['status' => BostaBookingStatus::REVIEW->value]);
    }

    private function dispatch(BostaReturnPickup $pickup): void
    {
        try {
            ProcessBostaReturnPickup::dispatch((int) $pickup->tenant_id, (int) $pickup->id);
        } catch (Throwable $error) {
            logger()->warning('Bosta return pickup retained after enqueue failure.', ['pickup_id' => $pickup->id, 'error_type' => $error::class]);
        }
    }

    private function credentials(int $tenantId, int $bindingId): array
    {
        $credentials = $this->bookings->binding($tenantId, $bindingId)->decryptCredentials();
        abort_unless(is_string($credentials['api_key'] ?? null) && $credentials['api_key'] !== ''
            && is_string($credentials['webhook_secret'] ?? null) && strlen($credentials['webhook_secret']) >= 32,
            409, __('shippingprovider::bosta.credentials'));

        return $credentials;
    }

    private function tenantId(TenantAdmin $actor): int
    {
        $tenantId = $this->context->id();
        abort_unless($tenantId !== null && $tenantId === (int) $actor->tenant_id, 404);

        return $tenantId;
    }

    private function enabled(int $tenantId): bool
    {
        $allowed = array_map('trim', explode(',', (string) config('shippingprovider.bosta.tenants', '')));

        return (bool) config('shippingprovider.bosta.enabled') && ! config('shippingprovider.bosta.test_mode', true)
            && in_array((string) $tenantId, $allowed, true);
    }

    private function payload(BostaReturnPickup $pickup): array
    {
        $observation = $this->pickups->latestObservation($pickup);

        return ['available' => $this->enabled((int) $pickup->tenant_id), 'status' => $pickup->status->wireName(),
            'tracking_number' => $pickup->tracking_number, 'carrier_state' => $observation?->carrier_state,
            'exception_code' => $observation?->exception_code, 'observed_at' => $observation?->occurred_at];
    }
}
