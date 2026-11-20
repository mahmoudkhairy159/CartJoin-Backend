<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Order\App\Contracts\EffectiveShippingAddressInterface;
use Modules\Order\App\Repositories\OrderRepository;
use Modules\OrderReturn\App\Enums\ReturnStatus;
use Modules\OrderReturn\App\Models\ReturnRequest;
use Modules\ShippingProvider\App\Carriers\BostaTransportPolicy;
use Modules\ShippingProvider\App\Contracts\BostaReturnPickupServiceInterface;
use Modules\ShippingProvider\App\Contracts\BostaTransportInterface;
use Modules\ShippingProvider\App\Enums\BostaBookingStatus;
use Modules\ShippingProvider\App\Jobs\ProcessBostaReturnPickup;
use Modules\ShippingProvider\App\Models\BostaReturnPickup;
use Modules\ShippingProvider\App\Repositories\BostaBookingRepository;
use Modules\ShippingProvider\App\Repositories\BostaReturnPickupRepository;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use RuntimeException;
use Throwable;

final readonly class BostaReturnPickupService implements BostaReturnPickupServiceInterface
{
    private const int CUSTOMER_RETURN_PICKUP = 25;

    public function __construct(
        private TenantContextInterface $context,
        private OrderRepository $orders,
        private EffectiveShippingAddressInterface $addresses,
        private BostaBookingRepository $bookings,
        private BostaReturnPickupRepository $pickups,
        private BostaTransportInterface $client,
        private BostaTransportPolicy $transport,
    ) {}

    public function show(TenantAdmin $actor, int $returnId): array
    {
        $tenantId = $this->tenantId($actor);
        $return = ReturnRequest::where('tenant_id', $tenantId)->findOrFail($returnId);
        $pickup = $this->pickups->forReturn($tenantId, $returnId);
        $available = false;
        $operational = $this->transport->allows($tenantId, false);
        if (! $pickup && $operational && $return->status === ReturnStatus::APPROVED && ! $return->shipments()->exists()) {
            $bookings = $this->pickups->outboundBookings($tenantId, (int) $return->order_id);
            $available = $bookings->count() === 1 && $this->pickups->observedOutboundDelivery($bookings->first());
        }

        return $pickup ? $this->payload($pickup, $return) : [
            'available' => $available, 'operational' => $operational, 'status' => null,
            'can_recover' => false, 'can_withdraw' => false, 'has_unresolved_pickup' => false, 'manual_allowed' => false,
        ];
    }

    public function queue(TenantAdmin $actor, int $returnId): array
    {
        $tenantId = $this->tenantId($actor);
        DB::transaction(function () use ($actor, $returnId, $tenantId): void {
            $return = $this->lockReturn($tenantId, $returnId);
            if ($this->pickups->forReturn($tenantId, $returnId, lock: true)) {
                return;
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
        }, 3);

        return $this->show($actor, $returnId);
    }

    public function recover(TenantAdmin $actor, int $returnId, string $tracking, int $revision): array
    {
        $tenantId = $this->tenantId($actor);
        $return = ReturnRequest::where('tenant_id', $tenantId)->findOrFail($returnId);
        abort_unless($this->transport->allows($tenantId, false), 404);
        $pickup = $this->pickups->forReturn($tenantId, $returnId);
        abort_unless($pickup && $this->canRecover($return, $pickup) && $pickup->receipt_revision === $revision,
            409, __('shippingprovider::bosta.reverse-recovery-conflict'));
        $credentials = $this->credentials($tenantId, (int) $pickup->binding_id, pickup: $pickup);
        try {
            $evidence = $this->client->returnPickupEvidence($tenantId, $credentials['api_key'], $tracking);
        } catch (ConnectionException|RuntimeException) {
            abort(409, __('shippingprovider::bosta.reverse-recovery-unverified'));
        }
        $delivery = $evidence->delivery;
        $deliveryId = $this->matchedDelivery($pickup, $delivery, $tracking);
        $state = (int) ($delivery['state']['code'] ?? 0);
        abort_unless($evidence->manualReleaseConfirmed || ($state > 0 && $state !== BostaReturnPickup::CARRIER_CANCELLED),
            409, __('shippingprovider::bosta.reverse-recovery-unverified'));

        DB::transaction(function () use ($tenantId, $returnId, $revision, $pickup, $credentials, $deliveryId, $tracking, $evidence): void {
            $return = $this->lockReturn($tenantId, $returnId);
            $work = $this->pickups->forReturn($tenantId, $returnId, lock: true);
            abort_unless($work && $this->canRecover($return, $work) && $work->receipt_revision === $revision
                && $work->id === $pickup->id && $work->binding_id === $pickup->binding_id && $work->reference === $pickup->reference
                && $work->outbound_booking_id === $pickup->outbound_booking_id,
                409, __('shippingprovider::bosta.reverse-recovery-conflict'));
            $currentCredentials = $this->credentials($tenantId, (int) $work->binding_id, lock: true, pickup: $work);
            abort_unless(hash_equals($credentials['api_key'], $currentCredentials['api_key']), 409, __('shippingprovider::bosta.reverse-recovery-conflict'));
            $this->matchedDelivery($work, $evidence->delivery, $tracking);

            if ($evidence->manualReleaseConfirmed) {
                $work->update([
                    'status' => BostaBookingStatus::CLOSED, 'delivery_id' => $deliveryId, 'tracking_number' => $tracking,
                    'receipt_revision' => $work->receipt_revision + 1,
                ]);

                return;
            }

            $this->attachLocked($return, $work, $deliveryId, $tracking);
        }, 3);

        return $this->show($actor, $returnId);
    }

    public function withdraw(TenantAdmin $actor, int $returnId): array
    {
        $tenantId = $this->tenantId($actor);
        DB::transaction(function () use ($tenantId, $returnId): void {
            $return = $this->lockReturn($tenantId, $returnId);
            $pickup = $this->pickups->forReturn($tenantId, $returnId, lock: true);
            abort_unless($pickup, 404);
            if ($pickup->status === BostaBookingStatus::CLOSED) {
                return;
            }
            abort_unless($return->status === ReturnStatus::APPROVED && $pickup->mayWithdraw(),
                409, __('shippingprovider::bosta.reverse-withdraw-blocked'));
            $pickup->update([
                'status' => BostaBookingStatus::CLOSED,
                'receipt_revision' => $pickup->receipt_revision + 1,
            ]);
        }, 3);

        return $this->show($actor, $returnId);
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
        if ($pickup->status !== BostaBookingStatus::QUEUED || ! $this->transport->allows($tenantId, false)) {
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
                $work->update([
                    'status' => BostaBookingStatus::SUBMITTING, 'submitted_at' => now(),
                    'receipt_revision' => $work->receipt_revision + 1,
                ]);

                return [
                    'type' => self::CUSTOMER_RETURN_PICKUP, 'businessReference' => $work->reference, 'uniqueBusinessReference' => $work->reference,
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
            $credentials = $this->credentials($tenantId, (int) $pickup->binding_id, pickup: $pickup);
            $delivery = $this->client->createDelivery($tenantId, false, $credentials['api_key'], $payload, '0.00');
            DB::transaction(function () use ($pickup, $tenantId, $credentials, $delivery): void {
                $return = $this->lockReturn($tenantId, (int) $pickup->return_id);
                $work = $this->pickups->forReturn($tenantId, (int) $return->id, lock: true);
                abort_unless($this->transport->allows($tenantId, false) && $work
                    && $work->reference === $pickup->reference && $work->binding_id === $pickup->binding_id
                    && $work->outbound_booking_id === $pickup->outbound_booking_id, 409);
                $currentCredentials = $this->credentials($tenantId, (int) $work->binding_id, lock: true, pickup: $work);
                abort_unless(hash_equals($credentials['api_key'], $currentCredentials['api_key']), 409);
                $tracking = $delivery['trackingNumber'] ?? null;
                abort_unless(is_string($tracking) || is_int($tracking), 409);
                $deliveryId = $this->matchedDelivery($work, $delivery, (string) $tracking);
                abort_if((int) $this->pickups->latestObservation($work)?->carrier_state === BostaReturnPickup::CARRIER_CANCELLED,
                    409, __('shippingprovider::bosta.reverse-recovery-unverified'));
                $this->attachLocked($return, $work, $deliveryId, (string) $tracking);
            }, 3);
        } catch (Throwable $error) {
            $this->markUncertain($pickup);
            logger()->warning('Bosta customer return pickup requires review.', ['pickup_id' => $pickup->id, 'error_type' => $error::class]);
        }
    }

    public function receive(array $payload, string $secret): void
    {
        $pickup = $this->pickups->byReference($payload['businessReference']);
        $tenantId = (int) $pickup->tenant_id;
        abort_unless($this->transport->allows($tenantId, false), 404);
        $tenant = Tenant::withoutActiveScope()->findOrFail($tenantId);
        $this->context->run($tenant, Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK, function () use ($payload, $secret, $pickup, $tenantId): void {
            $credentials = $this->credentials($tenantId, (int) $pickup->binding_id, pickup: $pickup);
            abort_unless(hash_equals($credentials['webhook_secret'], $secret), 401);
            abort_unless($this->hasSubmitted($pickup), 409);
            $tracking = (string) $payload['trackingNumber'];
            $delivery = $this->client->delivery($tenantId, false, $credentials['api_key'], $tracking);
            $deliveryId = $this->matchedDelivery($pickup, $delivery, $tracking);
            $state = (int) $payload['state'];
            $occurred = CarbonImmutable::createFromTimestampMs($payload['timeStamp'], 'UTC');
            abort_unless($deliveryId === $payload['_id'] && (int) ($delivery['state']['code'] ?? 0) === $state, 409);
            abort_if($occurred->isFuture() || $occurred->lt($pickup->created_at), 422);
            DB::transaction(function () use ($pickup, $payload, $tracking, $state, $occurred, $tenantId, $secret, $credentials, $delivery, $deliveryId): void {
                $return = $this->lockReturn($tenantId, (int) $pickup->return_id);
                $work = $this->pickups->forReturn($tenantId, (int) $return->id, lock: true);
                abort_unless($this->transport->allows($tenantId, false), 404);
                abort_unless($work && $work->reference === $pickup->reference && $work->binding_id === $pickup->binding_id
                    && $this->hasSubmitted($work), 409);
                $currentCredentials = $this->credentials($tenantId, (int) $work->binding_id, lock: true, pickup: $work);
                abort_unless(hash_equals($currentCredentials['webhook_secret'], $secret)
                    && hash_equals($currentCredentials['api_key'], $credentials['api_key']), 401);
                $this->matchedDelivery($work, $delivery, $tracking);
                $eventKey = hash('sha256', $deliveryId.':'.$state.':'.$payload['timeStamp']);
                if (! $this->pickups->retainObservation($work, $eventKey, $state,
                    isset($payload['exceptionCode']) ? (int) $payload['exceptionCode'] : null, $occurred)) {
                    return;
                }

                if ($state === BostaReturnPickup::CARRIER_CANCELLED || $work->status === BostaBookingStatus::BOOKED) {
                    $work->update([
                        'delivery_id' => $deliveryId, 'tracking_number' => $tracking,
                        'status' => $work->return_shipment_id === null ? BostaBookingStatus::REVIEW : $work->status,
                        'receipt_revision' => $work->receipt_revision + 1,
                    ]);

                    return;
                }

                $this->attachLocked($return, $work, $deliveryId, $tracking);
            }, 3);
        });
    }

    public function reconcile(): void
    {
        foreach ($this->pickups->work($this->transport->eligibleTenants(false)) as $pickup) {
            $this->dispatch($pickup);
        }
    }

    private function attachLocked(ReturnRequest $return, BostaReturnPickup $work, mixed $deliveryId, string $tracking): void
    {
        $this->assertDeliveryIdentity($work, $deliveryId, $tracking);
        abort_unless($this->hasSubmitted($work), 409);
        if ($work->return_shipment_id !== null) {
            return;
        }
        abort_unless($return->status === ReturnStatus::APPROVED && ! $return->shipments()->exists(), 409);
        $shipment = $return->shipments()->create(['carrier' => 'Bosta', 'tracking_number' => $tracking]);
        $work->update([
            'delivery_id' => $deliveryId, 'tracking_number' => $tracking, 'return_shipment_id' => $shipment->id,
            'status' => BostaBookingStatus::BOOKED, 'receipt_revision' => $work->receipt_revision + 1,
        ]);
    }

    private function matchedDelivery(BostaReturnPickup $pickup, array $delivery, string $tracking): string
    {
        $type = $delivery['type'] ?? null;
        $type = is_array($type) ? ($type['code'] ?? null) : $type;
        $returnedTracking = $delivery['trackingNumber'] ?? null;
        abort_unless(($delivery['businessReference'] ?? null) === $pickup->reference
            && ($delivery['uniqueBusinessReference'] ?? $pickup->reference) === $pickup->reference
            && in_array($type, [self::CUSTOMER_RETURN_PICKUP, (string) self::CUSTOMER_RETURN_PICKUP, 'CUSTOMER_RETURN_PICKUP'], true)
            && (is_string($returnedTracking) || is_int($returnedTracking)) && (string) $returnedTracking === $tracking,
            409, __('shippingprovider::bosta.reverse-recovery-unverified'));
        $deliveryId = $delivery['_id'] ?? null;
        $this->assertDeliveryIdentity($pickup, $deliveryId, $tracking);

        return $deliveryId;
    }

    private function assertDeliveryIdentity(BostaReturnPickup $pickup, mixed $deliveryId, string $tracking): void
    {
        abort_unless(is_string($deliveryId) && trim($deliveryId) !== '' && strlen($deliveryId) <= 90
            && preg_match('/^[A-Za-z0-9_-]{1,90}$/D', $tracking)
            && ($pickup->delivery_id === null || $pickup->delivery_id === $deliveryId)
            && ($pickup->tracking_number === null || $pickup->tracking_number === $tracking),
            409, __('shippingprovider::bosta.reverse-recovery-unverified'));
    }

    private function hasSubmitted(BostaReturnPickup $pickup): bool
    {
        return $pickup->submitted_at !== null && in_array($pickup->status,
            [BostaBookingStatus::SUBMITTING, BostaBookingStatus::REVIEW, BostaBookingStatus::BOOKED], true);
    }

    private function canRecover(ReturnRequest $return, BostaReturnPickup $pickup): bool
    {
        return $pickup->status === BostaBookingStatus::REVIEW && $pickup->submitted_at !== null
            && $pickup->return_shipment_id === null && (int) $pickup->order_id === (int) $return->order_id
            && $return->status === ReturnStatus::APPROVED && ! $return->shipments()->exists()
            && $this->transport->allows((int) $return->tenant_id, false);
    }

    private function assertReady(ReturnRequest $return): array
    {
        $tenantId = (int) $return->tenant_id;
        $address = $this->addresses->forOrder($tenantId, (int) $return->order_id);
        abort_unless($this->transport->allows($tenantId, false) && $return->status === ReturnStatus::APPROVED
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
            ->increment('receipt_revision', 1, ['status' => BostaBookingStatus::REVIEW->value]);
    }

    private function dispatch(BostaReturnPickup $pickup): void
    {
        try {
            ProcessBostaReturnPickup::dispatch((int) $pickup->tenant_id, (int) $pickup->id);
        } catch (Throwable $error) {
            logger()->warning('Bosta return pickup retained after enqueue failure.', ['pickup_id' => $pickup->id, 'error_type' => $error::class]);
        }
    }

    private function credentials(int $tenantId, int $bindingId, bool $lock = false, ?BostaReturnPickup $pickup = null): array
    {
        $binding = $this->bookings->binding($tenantId, $bindingId, $lock);
        abort_if($pickup && ! $this->pickups->hasMatchingOutboundBinding($pickup, (int) $binding->provider_id), 409,
            __('shippingprovider::bosta.reverse-recovery-unverified'));
        $credentials = $binding->decryptCredentials();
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

    private function payload(BostaReturnPickup $pickup, ReturnRequest $return): array
    {
        $observation = $this->pickups->latestObservation($pickup);

        return ['available' => false, 'operational' => $this->transport->allows((int) $pickup->tenant_id, false),
            'status' => $pickup->status->wireName(), 'revision' => $pickup->receipt_revision,
            'can_recover' => $this->canRecover($return, $pickup), 'has_unresolved_pickup' => $pickup->hasUnresolvedPickup(),
            'can_withdraw' => $return->status === ReturnStatus::APPROVED && $pickup->mayWithdraw(),
            'needs_attention' => $pickup->status === BostaBookingStatus::REVIEW
                || ($pickup->status !== BostaBookingStatus::CLOSED && ((int) ($observation?->carrier_state ?? 0) === BostaReturnPickup::CARRIER_CANCELLED
                    || $observation?->exception_code !== null)),
            'manual_allowed' => $pickup->status === BostaBookingStatus::CLOSED && $pickup->return_shipment_id === null
                && $return->status === ReturnStatus::APPROVED && ! $return->shipments()->exists(),
            'tracking_number' => $pickup->tracking_number, 'carrier_state' => $observation?->carrier_state,
            'exception_code' => $observation?->exception_code, 'observed_at' => $observation?->occurred_at];
    }
}
