<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Shipping\App\Contracts\CarrierDeliveryExceptionInterface;
use Modules\Shipping\App\Enums\ShipmentDeliveryExceptionState;
use Modules\Shipping\App\Enums\ShipmentStatus;
use Modules\Shipping\App\Models\Shipment;
use Modules\Shipping\App\Models\ShipmentDeliveryException;
use Modules\Shipping\App\Repositories\ShipmentDeliveryExceptionRepository;
use Modules\Shipping\App\Repositories\ShipmentRepository;

final class ShipmentDeliveryExceptionService implements CarrierDeliveryExceptionInterface
{
    public function __construct(
        private readonly ShipmentDeliveryExceptionRepository $exceptions,
        private readonly ShipmentRepository $shipments,
    ) {}

    public function command(int $tenantId, int $shipmentId, int $actorId, array $command): Shipment
    {
        return DB::transaction(function () use ($tenantId, $shipmentId, $actorId, $command): Shipment {
            $shipment = $this->shipments->lockExisting($tenantId, $shipmentId);
            $key = $command['idempotency_key'];
            $source = hash('sha256', 'store:'.$key);
            $reason = trim($command['reason']);
            $latest = $this->exceptions->latest($shipment);
            $replayedReport = $this->exceptions->bySource($shipment, $source);
            $replayedAck = $this->exceptions->byAcknowledgment($shipment, $key);
            if ($replayedReport !== null || $replayedAck !== null) {
                abort_unless(
                    ($command['action'] === 'report_attempt' && $replayedReport?->reason === $reason
                        && (int) $replayedReport->reported_by_id === $actorId)
                    || ($command['action'] === 'acknowledge' && $replayedAck?->acknowledgment_reason === $reason
                        && (int) $replayedAck->acknowledged_by_id === $actorId && (int) $replayedAck->id === (int) $command['exception_id']),
                    409,
                );

                return $shipment->load('deliveryException');
            }

            $action = $command['action'];
            if (! in_array($action, self::actions($shipment, $latest), true)) {
                throw ValidationException::withMessages(['action' => __('shipping::app.fulfillment.errors.exception_action')]);
            }
            if ($action === 'acknowledge') {
                abort_unless((int) $latest->id === (int) $command['exception_id'], 409);
                $latest->update(['acknowledgment_key' => $key, 'acknowledged_by_id' => $actorId,
                    'acknowledged_at' => now(), 'acknowledgment_reason' => $reason]);
            } else {
                $this->exceptions->record($shipment, ['state' => ShipmentDeliveryExceptionState::ATTEMPT_FAILED,
                    'reason' => $reason, 'source_key' => $source, 'occurred_at' => CarbonImmutable::now('UTC'),
                    'reported_by_id' => $actorId, 'attempt_count' => min(65535, ($latest?->attempt_count ?? 0) + 1)]);
            }

            return $shipment->load('deliveryException');
        }, 3);
    }

    public function recordCarrier(Shipment $shipment, string $reference, ShipmentDeliveryExceptionState $state,
        CarbonImmutable $at, ?int $carrierState = null, ?int $reasonCode = null, ?int $attemptCount = null): void
    {
        $key = hash('sha256', 'carrier:'.$reference);
        if ($this->exceptions->bySource($shipment, $key)) {
            return;
        }

        $latest = $this->exceptions->latest($shipment);
        $cleared = $shipment->verified_status_at?->gt($at) || $latest?->occurred_at->gt($at);
        $this->exceptions->record($shipment, ['state' => $state, 'source_key' => $key, 'occurred_at' => $at,
            'carrier_state' => $carrierState, 'reason_code' => $reasonCode,
            'attempt_count' => max($attemptCount ?? 0, $latest?->attempt_count ?? 0),
            'cleared_at' => $cleared ? now() : null]);
    }

    public function recordProgress(Shipment $shipment, CarbonImmutable $at): void
    {
        $this->exceptions->clearThrough($shipment, $at);
    }

    public static function actions(Shipment $shipment, ?ShipmentDeliveryException $latest): array
    {
        if ($shipment->voided_at !== null) {
            return [];
        }
        $actions = [];
        if (in_array($shipment->verified_status, [ShipmentStatus::DISPATCHED, ShipmentStatus::IN_TRANSIT], true)
            && ($latest === null || $latest->cleared_at !== null || $latest->state === ShipmentDeliveryExceptionState::ATTEMPT_FAILED)) {
            $actions[] = 'report_attempt';
        }
        if ($latest && $latest->cleared_at === null && $latest->acknowledged_at === null) {
            $actions[] = 'acknowledge';
        }

        return $actions;
    }
}
