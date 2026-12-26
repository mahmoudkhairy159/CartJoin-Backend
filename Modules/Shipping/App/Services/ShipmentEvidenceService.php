<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Support\Facades\DB;
use Modules\Shipping\App\Contracts\CarrierObservationInterface;
use Modules\Shipping\App\Contracts\FulfillmentProjectionInterface;
use Modules\Shipping\App\Contracts\ShipmentEventRepositoryInterface;
use Modules\Shipping\App\Contracts\ShipmentEvidenceRepositoryInterface;
use Modules\Shipping\App\DTOs\VerifiedCarrierObservation;
use Modules\Shipping\App\Enums\ShipmentDeliveryExceptionState;
use Modules\Shipping\App\Enums\ShipmentEvidenceSource;
use Modules\Shipping\App\Enums\ShipmentStatus;
use Modules\Shipping\App\Models\ShipmentFulfillmentEvidence;

final class ShipmentEvidenceService implements CarrierObservationInterface
{
    public function __construct(private readonly ShipmentEvidenceRepositoryInterface $repository,
        private readonly ShipmentEventRepositoryInterface $events,
        private readonly TenantContextInterface $context,
        private readonly FulfillmentProjectionInterface $projections,
        private readonly ShipmentLifecycleService $lifecycle,
        private readonly ShipmentDeliveryExceptionService $exceptions) {}

    public function recordCarrier(VerifiedCarrierObservation $observation): ?ShipmentFulfillmentEvidence
    {
        if ($observation->occurredAt->isFuture()) {
            throw new \InvalidArgumentException('Future carrier observations are not accepted.');
        }

        return DB::transaction(function () use ($observation): ?ShipmentFulfillmentEvidence {
            $shipment = $this->repository->lockShipment($observation->tenantId, $observation->shipmentId);
            $key = hash('sha256', $observation->providerId.':'.$observation->eventKey);
            $attributes = ['tenant_id' => $observation->tenantId, 'order_id' => (int) $shipment->order_id,
                'shipment_id' => $observation->shipmentId, 'source' => ShipmentEvidenceSource::AUTHENTICATED_CARRIER,
                'source_reference' => 'carrier:'.$observation->providerId.':receipt:'.$observation->receiptId,
                'source_key' => $key, 'status' => $observation->status, 'is_test' => $observation->isTest,
                'occurred_at' => $observation->occurredAt->utc()->toDateTimeString(), 'actor_type' => null, 'actor_id' => null];
            $hash = hash('sha256', json_encode([...$attributes, 'producer_hash' => $observation->payloadHash], JSON_THROW_ON_ERROR));
            $existing = $this->repository->findSource($observation->tenantId, ShipmentEvidenceSource::AUTHENTICATED_CARRIER, $key);
            if ($existing) {
                if (! hash_equals($existing->payload_hash, $hash)) {
                    throw new \DomainException('A carrier observation cannot replace its original evidence.');
                }

                return $existing;
            }

            if (! $this->lifecycle->acceptsVerified($shipment, $observation->status, $observation->occurredAt, $observation->isTest)) {
                if (! $observation->isTest) {
                    $this->exceptions->recordCarrier($shipment, $key, ShipmentDeliveryExceptionState::TRACKING_CONFLICT,
                        \Carbon\CarbonImmutable::now('UTC'));
                }

                return null;
            }

            $receipt = $this->repository->record([...$attributes, 'payload_hash' => $hash, 'recorded_at' => now()]);
            $this->events->create(['tenant_id' => $shipment->tenant_id, 'shipment_id' => $shipment->id,
                'status' => $observation->status, 'occurred_at' => $observation->occurredAt,
                'description' => $observation->description, 'location' => $observation->location,
                'is_verified' => 1, 'is_test' => (int) $observation->isTest]);
            if (! $observation->isTest) {
                $this->lifecycle->applyVerified($shipment, $observation->status, $observation->occurredAt);
                if (in_array($observation->status, [ShipmentStatus::IN_TRANSIT, ShipmentStatus::DELIVERED], true)) {
                    $this->exceptions->recordProgress($shipment, $observation->occurredAt);
                }
            }

            if ($this->context->id() === null) {
                // Resolve from the already verified, freshly locked parcel owner, not a request body.
                $this->context->run($this->repository->tenantForVerifiedShipment($shipment),
                    Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK,
                    fn () => $this->projections->request((int) $shipment->tenant_id, (int) $shipment->order_id));
            } else {
                $this->projections->request((int) $shipment->tenant_id, (int) $shipment->order_id);
            }

            return $receipt;
        }, 3);
    }
}
