<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Shipping\App\Contracts\CarrierDeliveryExceptionInterface;
use Modules\Shipping\App\Contracts\ShipmentDeliveryExceptionRepositoryInterface;
use Modules\Shipping\App\Contracts\ShipmentRepositoryInterface;
use Modules\Shipping\App\Enums\ShipmentDeliveryExceptionCommand;
use Modules\Shipping\App\Enums\ShipmentDeliveryExceptionState;
use Modules\Shipping\App\Enums\ShipmentStatus;
use Modules\Shipping\App\Models\Shipment;
use Modules\Shipping\App\Models\ShipmentDeliveryException;

final class ShipmentDeliveryExceptionService implements CarrierDeliveryExceptionInterface
{
    public function __construct(
        private readonly ShipmentDeliveryExceptionRepositoryInterface $exceptions,
        private readonly ShipmentRepositoryInterface $shipments,
    ) {}

    public function command(int $tenantId, int $shipmentId, int $actorId, array $command): Shipment
    {
        return DB::transaction(function () use ($tenantId, $shipmentId, $actorId, $command): Shipment {
            $shipment = $this->shipments->lockExisting($tenantId, $shipmentId);
            $key = strtolower($command['idempotency_key']);
            $source = hash('sha256', 'store:'.$key);
            $reason = trim($command['reason']);
            $action = $command['action'];
            $exceptionId = isset($command['exception_id']) ? (int) $command['exception_id'] : null;
            $followUp = isset($command['follow_up_at']) ? CarbonImmutable::parse($command['follow_up_at'])->utc() : null;
            $assignee = $action === 'assign_review' ? (int) ($command['assigned_to_id'] ?? $actorId) : null;
            $hash = hash('sha256', json_encode([$actorId, $action, $exceptionId, $reason, $followUp?->toIso8601String(), $assignee], JSON_THROW_ON_ERROR));
            if ($recordedHash = $this->exceptions->previousCommandHash($shipment, $key)) {
                abort_unless(hash_equals($recordedHash, $hash), 409);

                return $shipment->setRelation('deliveryException', $this->exceptions->latest($shipment));
            }
            $latest = $this->exceptions->latest($shipment);
            $replayedReport = $this->exceptions->bySource($shipment, $source);
            $replayedAck = $this->exceptions->byAcknowledgment($shipment, $key);
            if ($replayedReport !== null || $replayedAck !== null) {
                abort_unless(
                    ($action === 'report_attempt' && $replayedReport?->reason === $reason
                        && (int) $replayedReport->reported_by_id === $actorId)
                    || ($action === 'acknowledge' && $replayedAck?->acknowledgment_reason === $reason
                        && (int) $replayedAck->acknowledged_by_id === $actorId && (int) $replayedAck->id === $exceptionId),
                    409,
                );

                return $shipment->setRelation('deliveryException', $this->exceptions->latest($shipment));
            }

            abort_if($exceptionId !== null && (int) $latest?->id !== $exceptionId, 409);
            if (! in_array($action, self::actions($shipment, $latest), true)) {
                throw ValidationException::withMessages(['action' => __('shipping::app.fulfillment.errors.exception_action')]);
            }
            if ($action === 'report_attempt') {
                $this->exceptions->record($shipment, ['state' => ShipmentDeliveryExceptionState::ATTEMPT_FAILED,
                    'reason' => $reason, 'source_key' => $source, 'occurred_at' => CarbonImmutable::now('UTC'),
                    'reported_by_id' => $actorId, 'attempt_count' => min(65535, ($latest?->attempt_count ?? 0) + 1)]);
            } elseif ($action === 'acknowledge') {
                $this->exceptions->updateException($latest, ['acknowledgment_key' => $key, 'acknowledged_by_id' => $actorId,
                    'acknowledged_at' => now(), 'acknowledgment_reason' => $reason]);
            } else {
                $this->recordDisposition($shipment, $latest, $action, $actorId, $key, $hash, $reason, $followUp, $assignee);
            }

            return $shipment->setRelation('deliveryException', $this->exceptions->latest($shipment));
        }, 3);
    }

    private function recordDisposition(Shipment $shipment, ShipmentDeliveryException $exception, string $action,
        int $actorId, string $key, string $hash, string $reason, ?CarbonImmutable $followUp, ?int $assignee): void
    {
        if ($followUp && (! $followUp->isFuture() || $followUp->gt(now()->addDays(30)))) {
            throw ValidationException::withMessages(['follow_up_at' => __('shipping::app.fulfillment.errors.exception_follow_up')]);
        }
        if ($assignee !== null) {
            $this->exceptions->assertAssignee($shipment, $assignee);
        }
        $disposition = match ($action) {
            'record_retry' => ShipmentDeliveryExceptionCommand::RECORD_RETRY,
            'assign_review' => ShipmentDeliveryExceptionCommand::ASSIGN_REVIEW,
            'resolve_review' => ShipmentDeliveryExceptionCommand::RESOLVE_REVIEW,
        };
        $this->exceptions->updateException($exception, match ($disposition) {
            ShipmentDeliveryExceptionCommand::RECORD_RETRY => ['next_attempt_at' => $followUp],
            ShipmentDeliveryExceptionCommand::ASSIGN_REVIEW => ['assigned_to_id' => $assignee, 'review_due_at' => $followUp],
            ShipmentDeliveryExceptionCommand::RESOLVE_REVIEW => ['resolved_at' => now()],
        });
        $this->exceptions->recordCommand($shipment, $exception, ['request_key' => $key, 'request_hash' => $hash,
            'action' => $disposition->value, 'actor_id' => $actorId, 'reason' => $reason,
            'assigned_to_id' => $assignee, 'follow_up_at' => $followUp]);
    }

    public function recordCarrier(Shipment $shipment, string $reference, ShipmentDeliveryExceptionState $state,
        CarbonImmutable $at, ?int $carrierState = null, ?int $reasonCode = null, ?int $attemptCount = null): void
    {
        $key = hash('sha256', 'carrier:'.$reference);
        if ($this->exceptions->bySource($shipment, $key)) {
            return;
        }

        $latest = $this->exceptions->latest($shipment);
        if ($shipment->verified_status?->isTerminal()
            && ! in_array($state, [ShipmentDeliveryExceptionState::TRACKING_CONFLICT, ShipmentDeliveryExceptionState::RETURNED_TO_SENDER], true)
            && ! $shipment->verified_status_at->gt($at)) {
            $state = ShipmentDeliveryExceptionState::TRACKING_CONFLICT;
        }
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
        $inTransit = in_array($shipment->verified_status, [ShipmentStatus::DISPATCHED, ShipmentStatus::IN_TRANSIT], true);
        if ($inTransit
            && ($latest === null || $latest->cleared_at !== null || $latest->state === ShipmentDeliveryExceptionState::ATTEMPT_FAILED)) {
            $actions[] = 'report_attempt';
        }
        if ($latest === null || $latest->cleared_at !== null || $latest->resolved_at !== null) {
            return $actions;
        }
        if ($latest->acknowledged_at === null) {
            $actions[] = 'acknowledge';
        }
        if ($inTransit && in_array($latest->state, [ShipmentDeliveryExceptionState::ATTEMPT_FAILED,
            ShipmentDeliveryExceptionState::ON_HOLD, ShipmentDeliveryExceptionState::ACTION_REQUIRED], true)) {
            $actions[] = 'record_retry';
        }
        $actions[] = 'assign_review';
        if ($latest->assigned_to_id !== null) {
            $actions[] = 'resolve_review';
        }

        return $actions;
    }
}
