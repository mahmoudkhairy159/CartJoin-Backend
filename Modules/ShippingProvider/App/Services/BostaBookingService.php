<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Order\App\Contracts\EffectiveShippingAddressInterface;
use Modules\Order\App\Contracts\FulfillmentPaymentPolicyInterface;
use Modules\Order\App\Contracts\OrderAmendmentGuardInterface;
use Modules\Order\App\Contracts\PhysicalHandoffReadInterface;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\PaymentStatus;
use Modules\Shipping\App\Contracts\CarrierDeliveryExceptionInterface;
use Modules\Shipping\App\Contracts\CarrierObservationInterface;
use Modules\Shipping\App\Contracts\PackingManifestRepositoryInterface;
use Modules\Shipping\App\DTOs\VerifiedCarrierObservation;
use Modules\Shipping\App\Enums\PackingManifestState;
use Modules\Shipping\App\Enums\ShipmentDeliveryExceptionState;
use Modules\Shipping\App\Enums\ShipmentStatus;
use Modules\Shipping\App\Models\Shipment;
use Modules\ShippingProvider\App\Carriers\BostaTransportPolicy;
use Modules\ShippingProvider\App\Contracts\BostaBookingServiceInterface;
use Modules\ShippingProvider\App\Contracts\BostaTransportInterface;
use Modules\ShippingProvider\App\Enums\BostaBookingStatus;
use Modules\ShippingProvider\App\Jobs\ProcessBostaBooking;
use Modules\ShippingProvider\App\Models\BostaBooking;
use Modules\ShippingProvider\App\Models\TenantShippingProvider;
use Modules\ShippingProvider\App\Repositories\BostaBookingRepository;
use Modules\ShippingProvider\App\Repositories\ShipmentLabelRepository;
use Modules\ShippingProvider\App\Repositories\ShippingWebhookRepository;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final readonly class BostaBookingService implements BostaBookingServiceInterface
{
    public function __construct(
        private BostaBookingRepository $bookings,
        private ShipmentLabelRepository $labels,
        private PackingManifestRepositoryInterface $packing,
        private FulfillmentPaymentPolicyInterface $payment,
        private OrderAmendmentGuardInterface $amendments,
        private EffectiveShippingAddressInterface $addresses,
        private PhysicalHandoffReadInterface $handoffs,
        private ShippingWebhookRepository $receipts,
        private CarrierObservationInterface $observations,
        private CarrierDeliveryExceptionInterface $exceptions,
        private BostaTransportInterface $client,
        private BostaTransportPolicy $transport,
        private TenantContextInterface $context,
    ) {}

    public function request(int $tenantId, int $shipmentId, int $actorId, array $input): array
    {
        abort_unless($this->transport->allows($tenantId), 404);
        $binding = $this->bookings->binding($tenantId);
        $booking = DB::transaction(function () use ($tenantId, $shipmentId, $actorId, $input, $binding): BostaBooking {
            $providerId = (int) $binding->provider_id;
            $this->receipts->lockTenant($tenantId);
            $this->bookings->lockActiveProvider($providerId);
            $shipment = $this->labels->lockShipmentForWrite($tenantId, $shipmentId, $providerId);
            $binding = $this->bookings->binding($tenantId, (int) $binding->id, lock: true);
            $this->credentialsFromBinding($binding);
            $existing = $this->bookings->booking($tenantId, $shipmentId, lock: true);
            if ($existing && $existing->status !== BostaBookingStatus::FAILED) {
                abort_unless($existing->district_id === $input['district_id'] && $existing->parcel_size === $input['size'], 409);

                return $existing;
            }
            abort_if($shipment->tracking_number !== null || $this->labels->existingProviderLabel($tenantId, $shipmentId, (int) $binding->provider_id), 409);
            [$fingerprint, $cod] = $this->terms($shipment);

            $values = [
                'tenant_id' => $tenantId, 'shipment_id' => $shipmentId, 'binding_id' => $binding->id,
                'provider_id' => $binding->provider_id, 'actor_id' => $actorId, 'reference' => (string) Str::uuid(),
                'district_id' => $input['district_id'], 'parcel_size' => $input['size'], 'seal_fingerprint' => $fingerprint,
                'cod_due' => $cod, 'status' => BostaBookingStatus::QUEUED,
                'is_test' => $this->transport->testMode(),
            ];
            $this->deliveryPayload($shipment, new BostaBooking($values), 1);
            if ($existing) {
                $existing->update($values);

                return $existing;
            }

            return BostaBooking::create($values);
        }, 3);
        if ($booking->status === BostaBookingStatus::QUEUED) {
            $this->dispatch((int) $booking->id);
        }

        return $this->payload($booking->refresh());
    }

    public function show(int $tenantId, int $shipmentId): array
    {
        $shipment = $this->labels->findShipment($tenantId, $shipmentId);
        $booking = $this->bookings->booking($tenantId, $shipmentId);
        $payload = $booking ? $this->payload($booking) : ['available' => $this->transport->allows($tenantId), 'status' => null];
        if ($booking && $booking->status !== BostaBookingStatus::FAILED) {
            return [...$payload, 'can_book' => false, 'booking_blocker' => null];
        }

        $blocker = $this->bookingBlocker($shipment, $payload['available']);

        return [...$payload, 'can_book' => $blocker === null, 'booking_blocker' => $blocker];
    }

    private function bookingBlocker(Shipment $shipment, bool $available): ?array
    {
        if (! $available) {
            return ['code' => 'disabled', 'message' => __('shippingprovider::bosta.booking-disabled')];
        }
        try {
            $binding = $this->bookings->binding((int) $shipment->tenant_id);
            $this->credentialsFromBinding($binding);
        } catch (ModelNotFoundException|HttpExceptionInterface) {
            return ['code' => 'credentials', 'message' => __('shippingprovider::bosta.credentials')];
        }
        if ($shipment->tracking_number !== null
            || $this->labels->existingProviderLabel((int) $shipment->tenant_id, (int) $shipment->id, (int) $binding->provider_id)) {
            return ['code' => 'tracking_present', 'message' => __('shippingprovider::bosta.tracking-present')];
        }
        try {
            $this->terms($shipment, lockManifest: false);
            $this->deliveryAddress($shipment);
        } catch (HttpExceptionInterface $error) {
            $code = match ($error->getMessage()) {
                __('shippingprovider::bosta.cod-scope') => 'cod_scope',
                __('shippingprovider::bosta.address') => 'address',
                default => 'not_ready',
            };

            return ['code' => $code, 'message' => $error->getMessage()];
        }

        return null;
    }

    public function recover(int $tenantId, int $shipmentId, string $trackingNumber): array
    {
        $booking = $this->bookings->booking($tenantId, $shipmentId);
        abort_unless($booking?->status === BostaBookingStatus::REVIEW, 404);
        abort_unless($this->transport->allows($tenantId), 404);
        $this->assertMode($booking);
        $credentials = $this->credentials($tenantId, (int) $booking->binding_id);
        $delivery = $this->client->delivery($tenantId, $booking->is_test, $credentials['api_key'], $trackingNumber);
        abort_unless(($delivery['businessReference'] ?? null) === $booking->reference, 409);
        $booking = $this->attach($booking, $delivery);
        $this->dispatch((int) $booking->id);

        return $this->payload($booking);
    }

    public function waybill(int $tenantId, int $shipmentId): string
    {
        $booking = $this->bookings->booking($tenantId, $shipmentId);
        $path = $booking ? $this->waybillPath($booking) : null;
        abort_unless($path && $booking->label_path === $path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->path($path);
    }

    public function withdraw(int $tenantId, int $shipmentId): array
    {
        $booking = $this->bookings->booking($tenantId, $shipmentId);
        abort_unless($booking, 404);
        $withdrawn = DB::transaction(function () use ($tenantId, $shipmentId): BostaBooking {
            $this->receipts->lockTenant($tenantId);
            $work = $this->bookings->booking($tenantId, $shipmentId, lock: true);
            abort_unless($work?->status === BostaBookingStatus::QUEUED, 409, __('shippingprovider::bosta.withdraw-blocked'));
            $work->update(['status' => BostaBookingStatus::FAILED]);

            return $work;
        }, 3);

        return $this->payload($withdrawn);
    }

    public function process(int $id): void
    {
        $booking = BostaBooking::query()->find($id);
        if (! $booking) {
            return;
        }
        $tenant = Tenant::query()->findOrFail($booking->tenant_id);
        $this->context->run($tenant, Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK, function () use ($booking): void {
            $tenantId = (int) $booking->tenant_id;
            $shipmentId = (int) $booking->shipment_id;
            if ($booking->status === BostaBookingStatus::SUBMITTING) {
                BostaBooking::query()->whereKey($booking->id)->where('status', BostaBookingStatus::SUBMITTING->value)
                    ->where('updated_at', '<', now()->subMinutes(5))->update(['status' => BostaBookingStatus::REVIEW->value]);

                return;
            }
            if ($booking->status === BostaBookingStatus::QUEUED && $this->transport->allows($tenantId, $booking->is_test)) {
                $claimed = false;
                try {
                    $payload = DB::transaction(function () use ($booking, $tenantId, $shipmentId): ?array {
                        $shipment = $this->labels->lockShipmentForWrite($tenantId, $shipmentId, (int) $booking->provider_id);
                        $work = $this->bookings->booking($tenantId, $shipmentId, lock: true);
                        if ($work?->status !== BostaBookingStatus::QUEUED) {
                            return null;
                        }
                        $this->assertMode($work);
                        $actor = TenantAdmin::query()->where('tenant_id', $tenantId)->find($work->actor_id);
                        abort_unless($actor && $actor->is_active && ! $actor->blocked && $actor->deleted_by_user_at === null
                            && $actor->hasPermission('shipping-labels.create'), 403);
                        [$seal, $cod, $items] = $this->terms($shipment);
                        abort_unless($seal === $work->seal_fingerprint && $cod === $work->cod_due && ! $shipment->tracking_number, 409);
                        $payload = $this->deliveryPayload($shipment, $work, $items);
                        $work->update(['status' => BostaBookingStatus::SUBMITTING]);

                        return $payload;
                    }, 3);
                    if ($payload === null) {
                        return;
                    }
                    $claimed = true;
                    $credentials = $this->credentials($tenantId, (int) $booking->binding_id);
                    $delivery = $this->client->createDelivery($tenantId, $booking->is_test, $credentials['api_key'], $payload, $booking->cod_due);
                    $booking = $this->attach($booking, $delivery);
                } catch (Throwable $error) {
                    BostaBooking::query()->whereKey($booking->id)
                        ->where('status', $claimed ? BostaBookingStatus::SUBMITTING->value : BostaBookingStatus::QUEUED->value)
                        ->update(['status' => $claimed ? BostaBookingStatus::REVIEW->value : BostaBookingStatus::FAILED->value]);
                    logger()->warning('Bosta booking requires review.', ['booking_id' => $booking->id, 'error_type' => $error::class]);

                    return;
                }
            }
            if ($booking->status === BostaBookingStatus::BOOKED && $booking->label_path === null
                && $this->transport->allows($tenantId, $booking->is_test)) {
                $this->generateWaybill($booking);
            }
        });
    }

    public function reconcile(): void
    {
        $work = $this->bookings->work($this->transport->eligibleTenants(), $this->transport->testMode());
        foreach ($work->orderBy('updated_at')->limit(50)->get() as $booking) {
            $this->dispatch((int) $booking->id);
        }
    }

    public function receive(array $payload, string $secret): void
    {
        $booking = $this->bookings->byReference($payload['businessReference']);
        $tenant = Tenant::query()->findOrFail($booking->tenant_id);
        $this->context->run($tenant, Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK, function () use ($booking, $payload, $secret): void {
            $tenantId = (int) $booking->tenant_id;
            abort_unless($this->transport->allows($tenantId), 404);
            $this->assertMode($booking);
            $shipmentId = (int) $booking->shipment_id;
            $credentials = $this->credentials($tenantId, (int) $booking->binding_id);
            abort_unless(hash_equals($credentials['webhook_secret'], $secret), 401);
            abort_unless(in_array($booking->status, [BostaBookingStatus::BOOKED, BostaBookingStatus::CLOSED], true) && $payload['_id'] === $booking->delivery_id
                && (string) $payload['trackingNumber'] === $booking->tracking_number, 409);
            $current = $this->client->delivery($tenantId, $booking->is_test, $credentials['api_key'], $booking->tracking_number);
            $state = (int) $payload['state'];
            $eventAt = CarbonImmutable::createFromTimestampMs($payload['timeStamp'], 'UTC');
            abort_if($eventAt->isFuture(), 422);
            abort_unless(($current['_id'] ?? null) === $booking->delivery_id && ($current['businessReference'] ?? null) === $booking->reference, 409);
            $corroborated = (int) ($current['state']['code'] ?? 0) === $state;
            if (! $corroborated) {
                $updatedAt = isset($current['updatedAt']) ? CarbonImmutable::parse($current['updatedAt']) : null;
                // A callback can arrive before the lookup reflects its change.
                // Retry unknown timing and retain provably older observations without projecting them.
                abort_unless($updatedAt && $eventAt->lt($updatedAt), 503);
            }
            $status = ! $corroborated || $booking->status === BostaBookingStatus::CLOSED ? null : match ($state) {
                21 => ShipmentStatus::DISPATCHED,
                24, 30, 41 => $payload['type'] === 'SEND' ? ShipmentStatus::IN_TRANSIT : null,
                45 => ShipmentStatus::DELIVERED,
                46 => ShipmentStatus::RETURNED,
                default => null,
            };
            $reported = $state === 45 && isset($payload['cod']) ? bcadd((string) $payload['cod'], '0', 2) : null;
            $collected = ! $booking->is_test && $corroborated && $reported !== null && is_numeric($current['cod'] ?? null)
                && bccomp((string) $current['cod'], $reported, 2) === 0 ? $reported : null;
            $eventKey = hash('sha256', $booking->delivery_id.':'.$state.':'.$payload['timeStamp']);
            $apiKey = $credentials['api_key'];
            DB::transaction(function () use ($tenantId, $shipmentId, $booking, $secret, $apiKey, $payload, $eventKey, $eventAt, $state, $status, $collected, $reported, $corroborated): void {
                $this->receipts->lockTenant($tenantId);
                abort_unless($this->transport->allows($tenantId), 404);
                $shipment = $this->receipts->shipment($tenantId, $shipmentId);
                abort_unless($shipment, 404);
                $work = $this->bookings->booking($tenantId, $shipmentId, lock: true);
                abort_unless($work && $work->id === $booking->id && $work->binding_id === $booking->binding_id
                    && $work->provider_id === $booking->provider_id && $work->reference === $booking->reference
                    && $work->delivery_id === $booking->delivery_id && $work->tracking_number === $booking->tracking_number
                    && $work->is_test === $booking->is_test
                    && in_array($work->status, [BostaBookingStatus::BOOKED, BostaBookingStatus::CLOSED], true), 409);
                $this->assertMode($work);
                $credentials = $this->credentialsFromBinding($this->bookings->binding($tenantId, (int) $work->binding_id, lock: true));
                abort_unless(hash_equals($credentials['webhook_secret'], $secret) && hash_equals($credentials['api_key'], $apiKey), 401);
                $stored = $this->bookings->storeObservation($work, $eventKey, [
                    'carrier_state' => $state, 'corroborated' => (int) $corroborated, 'exception_code' => $payload['exceptionCode'] ?? null,
                    'cod_collected' => null, 'cod_reported' => $reported, 'occurred_at' => $eventAt->format('Y-m-d H:i:s.v'),
                ]);
                if ($corroborated && $state === 48
                    && $shipment->status->value < ShipmentStatus::DISPATCHED->value
                    && ! $this->handoffs->hasForOrder($tenantId, (int) $shipment->order_id)) {
                    $work->update(['status' => BostaBookingStatus::CLOSED]);
                }
                if (! $stored) {
                    return;
                }
                if (! $work->is_test && $corroborated && ($exception = $this->deliveryException($state)) !== null && $status === null) {
                    $this->exceptions->recordCarrier($shipment, $eventKey, $exception, $eventAt, $state,
                        isset($payload['exceptionCode']) ? (int) $payload['exceptionCode'] : null,
                        isset($payload['numberOfAttempts']) ? (int) $payload['numberOfAttempts'] : null);
                }
                if ($status === null || $work->status === BostaBookingStatus::CLOSED) {
                    return;
                }
                $hash = hash('sha256', json_encode([$state, $eventKey, $collected], JSON_THROW_ON_ERROR));
                $receipt = $this->receipts->record($shipment, (int) $work->provider_id, $eventKey, $hash, [
                    'status' => $status->value, 'occurred_at' => $eventAt->toDateTimeString(),
                    'description' => null, 'location' => null,
                ]);
                $evidence = $this->observations->recordCarrier(new VerifiedCarrierObservation(
                    tenantId: $tenantId, shipmentId: $shipmentId, providerId: (int) $work->provider_id,
                    receiptId: (int) $receipt->id, eventKey: $eventKey, payloadHash: $hash,
                    status: $status, occurredAt: $eventAt, isTest: $work->is_test,
                ));
                if ($evidence && $collected !== null) {
                    $this->bookings->recordVerifiedCollection($work, $eventKey, $collected);
                }
                if ($evidence && ! $work->is_test && $status === ShipmentStatus::RETURNED) {
                    $this->exceptions->recordCarrier($shipment, $eventKey, ShipmentDeliveryExceptionState::RETURNED_TO_SENDER,
                        $eventAt, $state, isset($payload['exceptionCode']) ? (int) $payload['exceptionCode'] : null,
                        isset($payload['numberOfAttempts']) ? (int) $payload['numberOfAttempts'] : null);
                }
            }, 3);
        });
    }

    private function deliveryException(int $state): ?ShipmentDeliveryExceptionState
    {
        return match ($state) {
            47 => ShipmentDeliveryExceptionState::ATTEMPT_FAILED,
            48 => ShipmentDeliveryExceptionState::TERMINATED,
            49 => ShipmentDeliveryExceptionState::CANCELLED,
            100 => ShipmentDeliveryExceptionState::LOST,
            101 => ShipmentDeliveryExceptionState::DAMAGED,
            102 => ShipmentDeliveryExceptionState::INVESTIGATING,
            103 => ShipmentDeliveryExceptionState::ACTION_REQUIRED,
            105 => ShipmentDeliveryExceptionState::ON_HOLD,
            default => null,
        };
    }

    private function terms(Shipment $shipment, bool $lockManifest = true): array
    {
        $order = $shipment->order;
        $tenantId = (int) $shipment->tenant_id;
        abort_unless($order && (int) $order->tenant_id === $tenantId && $order->vendor_id === $shipment->vendor_id
            && $shipment->voided_at === null
            && $order->currency?->code === 'EGP' && $shipment->status->value < ShipmentStatus::DISPATCHED->value
            && in_array($order->status, [OrderStatus::CONFIRMED, OrderStatus::PROCESSING], true)
            && ! $this->amendments->hasPendingQuantityReduction($tenantId, (int) $order->id)
            && $this->payment->mayRelease($order), 409, __('shippingprovider::bosta.not-ready'));
        $manifest = $this->packing->manifest($order, lock: $lockManifest);
        abort_unless($manifest?->status === PackingManifestState::SEALED && $manifest->sealed_fingerprint, 409, __('shippingprovider::bosta.not-ready'));
        $items = collect($manifest->sealed_snapshot['allocations'] ?? [])->where('shipment_id', $shipment->id)->sum('quantity');
        abort_unless($items > 0, 409, __('shippingprovider::bosta.not-ready'));
        $cod = in_array($order->payment_status, [PaymentStatus::PAID, PaymentStatus::PARTIAL_REFUND], true)
            ? '0.00' : (string) $order->external_payment_due;
        abort_unless(preg_match('/^\d{1,5}\.\d{2}$/D', $cod), 409, __('shippingprovider::bosta.cod-scope'));
        if (bccomp($cod, '0', 2) > 0) {
            abort_unless(bccomp($cod, '30000.00', 2) <= 0
                && $this->packing->parcels($order)->whereNull('voided_at')->count() === 1
                && $order->invoice && $order->invoice->orders()->where('tenant_id', $tenantId)->count() === 1, 409, __('shippingprovider::bosta.cod-scope'));
        }

        return [$manifest->sealed_fingerprint, $cod, (int) $items];
    }

    private function deliveryPayload(Shipment $shipment, BostaBooking $booking, int $items): array
    {
        $address = $this->deliveryAddress($shipment);

        return [
            'type' => 10,
            'businessReference' => $booking->reference,
            'uniqueBusinessReference' => $booking->reference,
            'specs' => ['packageType' => 'Parcel', 'size' => $booking->parcel_size, 'packageDetails' => ['itemsCount' => $items]],
            'allowToOpenPackage' => false,
            'dropOffAddress' => array_filter([
                'city' => $address['city'], 'districtId' => $booking->district_id, 'firstLine' => $address['address_line_1'],
                'secondLine' => $address['address_line_2'] ?? null,
            ]),
            'receiver' => ['firstName' => $address['first_name'], 'lastName' => $address['last_name'], 'phone' => $address['phone']],
        ];
    }

    private function deliveryAddress(Shipment $shipment): array
    {
        $address = $this->addresses->forOrder((int) $shipment->tenant_id, (int) $shipment->order_id);
        abort_unless($address && strtoupper($address['country']) === 'EG' && mb_strlen($address['address_line_1']) > 5, 422, __('shippingprovider::bosta.address'));

        return $address;
    }

    private function attach(BostaBooking $booking, array $delivery): BostaBooking
    {
        $deliveryId = $delivery['_id'] ?? null;
        $tracking = (string) ($delivery['trackingNumber'] ?? '');
        abort_unless(($delivery['businessReference'] ?? null) === $booking->reference
            && is_string($deliveryId) && strlen($deliveryId) <= 90 && $deliveryId !== ''
            && preg_match('/^[A-Za-z0-9_-]{1,90}$/D', $tracking), 409);

        return DB::transaction(function () use ($booking, $deliveryId, $tracking): BostaBooking {
            $tenantId = (int) $booking->tenant_id;
            $shipment = $this->labels->lockShipmentForWrite($tenantId, (int) $booking->shipment_id, (int) $booking->provider_id);
            $work = $this->bookings->booking($tenantId, (int) $booking->shipment_id, lock: true);
            abort_unless($work && in_array($work->status, [BostaBookingStatus::SUBMITTING, BostaBookingStatus::REVIEW, BostaBookingStatus::BOOKED], true)
                && ($work->delivery_id === null || ($work->delivery_id === $deliveryId && $work->tracking_number === $tracking))
                && ($shipment->tracking_number === null || $shipment->tracking_number === $tracking), 409);
            $work->update(['status' => BostaBookingStatus::BOOKED, 'delivery_id' => $deliveryId, 'tracking_number' => $tracking]);
            $shipment->update(['tracking_number' => $tracking, 'carrier' => 'Bosta']);

            return $work;
        }, 3);
    }

    private function dispatch(int $id): void
    {
        try {
            ProcessBostaBooking::dispatch($id)->afterCommit();
        } catch (Throwable $error) {
            logger()->warning('Bosta booking could not be queued.', ['booking_id' => $id, 'error_type' => $error::class]);
        }
    }

    private function generateWaybill(BostaBooking $booking): void
    {
        $lease = BostaBooking::query()->whereKey($booking->id)->whereNull('label_path')->where('label_attempts', '<', 5)
            ->where(fn ($query) => $query->whereNull('label_attempted_at')->orWhere('label_attempted_at', '<', now()->subMinutes(5)))
            ->increment('label_attempts', 1, ['label_attempted_at' => now()]);
        if ($lease !== 1) {
            return;
        }
        try {
            $this->assertMode($booking);
            $credentials = $this->credentials((int) $booking->tenant_id, (int) $booking->binding_id);
            $pdf = $this->client->waybill((int) $booking->tenant_id, $booking->is_test, $credentials['api_key'], $booking->tracking_number);
            $path = $this->waybillPath($booking);
            abort_unless(Storage::disk('local')->put($path, $pdf), 503);
            $booking->update(['label_path' => $path]);
        } catch (Throwable $error) {
            logger()->warning('Could not retrieve Bosta waybill.', ['booking_id' => $booking->id, 'error_type' => $error::class]);
        }
    }

    private function credentials(int $tenantId, int $bindingId): array
    {
        return $this->credentialsFromBinding($this->bookings->binding($tenantId, $bindingId));
    }

    private function credentialsFromBinding(TenantShippingProvider $binding): array
    {
        $credentials = $binding->decryptCredentials();
        abort_unless(is_string($credentials['api_key'] ?? null) && $credentials['api_key'] !== ''
            && is_string($credentials['webhook_secret'] ?? null) && strlen($credentials['webhook_secret']) >= 32, 409, __('shippingprovider::bosta.credentials'));

        return $credentials;
    }

    private function assertMode(BostaBooking $booking): void
    {
        abort_unless($this->transport->allows((int) $booking->tenant_id, $booking->is_test), 409);
    }

    private function waybillPath(BostaBooking $booking): string
    {
        return 'bosta-waybills/'.$booking->tenant_id.'/'.$booking->reference.'.pdf';
    }

    private function payload(BostaBooking $booking): array
    {
        $observation = $this->bookings->latestObservation($booking);
        $collection = (int) ($observation?->carrier_state ?? 0) === 45 ? $observation
            : ($booking->cod_due !== '0.00' ? $this->bookings->latestDeliveryObservation($booking) : null);

        return [
            'available' => $this->transport->allows((int) $booking->tenant_id, $booking->is_test), 'status' => $booking->status->wireName(),
            'reference' => $booking->reference, 'tracking_number' => $booking->tracking_number,
            'waybill_available' => $booking->label_path !== null, 'cod_due' => $booking->cod_due,
            'waybill_needs_review' => $booking->label_path === null && $booking->label_attempts >= 5,
            'carrier_state' => $observation?->carrier_state, 'exception_code' => $observation?->exception_code,
            'cod_collected' => $collection?->cod_collected,
            'cod_reported' => $collection?->cod_reported,
            'is_test' => $booking->is_test,
        ];
    }
}
