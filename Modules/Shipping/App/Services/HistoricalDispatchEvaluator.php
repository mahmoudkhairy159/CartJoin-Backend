<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Services;

use Carbon\CarbonImmutable;
use Modules\Order\App\DTOs\PhysicalFulfillmentData;
use Modules\Shipping\App\Enums\FulfillmentActorType;
use Modules\Shipping\App\Enums\PackingManifestAction;
use Modules\Shipping\App\Enums\PackingManifestState;
use Modules\Shipping\App\Enums\ShipmentEvidenceSource;
use Modules\Shipping\App\Enums\ShipmentStatus;

/** Pure historical policy: no mutable parcel, allocation, refund or manifest reads. */
final readonly class HistoricalDispatchEvaluator
{
    public function __construct(private FulfillmentEvidenceEvaluator $physical) {}

    public function evaluate(?array $order, array $history, CarbonImmutable $asOf): array
    {
        $out = $this->unknown('missing_forward_order');
        if ($order === null || ! ($order['placement_proven'] ?? false)) {
            return $out;
        }
        $placed = $this->time($order['ordered_at'] ?? null);
        $recorded = $this->time($order['placement_recorded_at'] ?? null);
        if ($placed === null || $recorded === null || $placed->gte($asOf) || $recorded->gte($asOf)) {
            return $out;
        }
        $complete = ($history['complete'] ?? false) === true;
        $events = array_values(array_filter($history['events'] ?? [], fn ($row) => ($row['tenant_id'] ?? null) === ($order['tenant_id'] ?? null) && ($row['order_id'] ?? null) === ($order['order_id'] ?? null)
            && ($this->time($row['recorded_at'] ?? null)?->lt($asOf) ?? false)));
        $evidence = array_values(array_filter($history['evidence'] ?? [], fn ($row) => ($this->time($row['recorded_at'] ?? null)?->lt($asOf) ?? false)));
        $shipped = array_values(array_filter($order['receipts'] ?? [], fn ($row) => ($row['target_status'] ?? null) === 'shipped'
            && ($this->time($row['recorded_at'] ?? null)?->lt($asOf) ?? false)));
        $out['handoff_state'] = 'unknown';
        if (count($shipped) > 1) {
            return $this->unknown('ambiguous_whole_order_receipt');
        }
        if ($shipped === []) {
            if (($order['lifecycle_complete'] ?? false) && in_array($order['lifecycle_status'] ?? null,
                ['pending', 'confirmed', 'processing', 'cancelled'], true)) {
                $out['state'] = 'incomplete';
                $out['coverage_complete'] = $complete;
                $out['reason'] = $complete ? 'no_recorded_whole_dispatch' : 'shipping_history_incomplete';
            }
        } else {
            $receipt = $shipped[0];
            $originalRecorded = $this->time($receipt['recorded_at'] ?? null);
            if ($originalRecorded === null || $originalRecorded->lt($placed) || ! $this->validReceipt($order, $receipt)) {
                return $this->unknown('invalid_whole_order_receipt');
            }
            $out = ['state' => 'whole', 'occurred_at' => null, 'recorded_at' => $originalRecorded->toIso8601String(),
                'timing_source' => 'unknown', 'first_handoff_at' => null, 'handoff_state' => 'present',
                'is_test' => (bool) $receipt['is_test'], 'coverage_complete' => $complete, 'reason' => 'exact_dispatch_time_unknown'];
            $occurred = $this->time($receipt['occurred_at'] ?? null);
            if ($occurred !== null) {
                if ($occurred->lt($placed) || $occurred->gt($originalRecorded) || $occurred->gte($asOf)) {
                    return $this->unknown('invalid_dispatch_chronology');
                }
                $out['occurred_at'] = $occurred->toIso8601String();
                $out['timing_source'] = 'receipt';
                $out['reason'] = $complete ? null : 'shipping_history_incomplete';
            } elseif ($complete) {
                $seals = array_values(array_filter($events, fn ($row) => ($row['action'] ?? null) === PackingManifestAction::SEALED->value
                    && ($row['manifest_id'] ?? null) === $receipt['manifest_reference']
                    && ($row['result_revision'] ?? null) === $receipt['manifest_revision']
                    && ($this->time($row['recorded_at'])?->lte($originalRecorded) ?? false)));
                if (count($seals) === 1 && $this->matchesSeal($order, $receipt, $seals[0]['snapshot'] ?? null)) {
                    $snapshot = $seals[0]['snapshot'];
                    $snapshot['ordered_at'] = $placed->toIso8601String();
                    $manifest = ['id' => $receipt['manifest_reference'], 'tenant_id' => $order['tenant_id'], 'order_id' => $order['order_id'],
                        'status' => PackingManifestState::SEALED->value, 'revision' => $receipt['manifest_revision'],
                        'sealed_revision' => $receipt['manifest_revision'], 'sealed_snapshot' => $snapshot,
                        'sealed_fingerprint' => hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR))];
                    // Later delivery/transit observations are normal; an explicit dispatch asserted after
                    // the original decision is inconsistent with refining that decision and stays visible.
                    $parcelIds = array_column($snapshot['parcels'], 'id');
                    $selected = array_values(array_filter($evidence, fn ($row) => in_array($row['shipment_id'] ?? null, $parcelIds, true)
                        && (($row['status'] ?? null) === ShipmentStatus::DISPATCHED->value
                            || ($this->time($row['occurred_at'] ?? null)?->lte($originalRecorded) ?? false))));
                    $observationTimesValid = count(array_filter($selected, fn ($row) => $this->time($row['occurred_at'] ?? null) === null
                        || ! ($this->time($row['recorded_at'] ?? null)?->gte($this->time($row['occurred_at'] ?? null)) ?? false))) === 0;
                    $assessment = $observationTimesValid ? $this->physical->assess($snapshot, $manifest, $selected, $originalRecorded) : null;
                    if ($assessment !== null && $assessment->packingComplete && $assessment->allDispatched && $assessment->dispatchedAt !== null
                        && $assessment->blockers === [] && $assessment->isTest === $out['is_test']) {
                        $out['occurred_at'] = $assessment->dispatchedAt->toIso8601String();
                        $out['timing_source'] = 'refined';
                        $out['reason'] = null;
                    } else {
                        $out['reason'] = 'original_parcel_dispatch_time_unproven';
                    }
                } else {
                    $out['reason'] = 'frozen_seal_missing_or_mismatched';
                }
            }
        }

        return $this->handoff($out, $order, $events, $evidence, $placed, $asOf, $complete);
    }

    private function validReceipt(array $order, array $receipt): bool
    {
        try {
            $items = PhysicalFulfillmentData::normalizeItems($receipt['quantity_snapshot'] ?? []);
            if (hash('sha256', json_encode($items, JSON_THROW_ON_ERROR)) !== ($receipt['items_hash'] ?? null)
                || ! is_string($receipt['proof_hash'] ?? null) || ! preg_match('/^[a-f0-9]{64}$/D', $receipt['proof_hash'])
                || ! is_bool($receipt['is_test'] ?? null) || ! is_int($receipt['manifest_reference'] ?? null)
                || ! is_int($receipt['manifest_revision'] ?? null) || $receipt['manifest_reference'] < 1 || $receipt['manifest_revision'] < 1) {
                return false;
            }
            foreach ($items as $item) {
                if ($item['vendor_id'] !== $order['vendor_id']) {
                    return false;
                }
            }
            $event = $receipt['event_snapshot'] ?? [];

            return ($event['tenant_id'] ?? null) === $order['tenant_id'] && ($event['order_id'] ?? null) === $order['order_id']
                && ($event['status'] ?? null) === 'shipped';
        } catch (\InvalidArgumentException|\JsonException) {
            return false;
        }
    }

    private function matchesSeal(array $order, array $receipt, mixed $seal): bool
    {
        if (! is_array($seal) || ! array_key_exists('vendor_id', $seal)) {
            return false;
        }
        foreach (['tenant_id', 'order_id', 'vendor_id'] as $field) {
            if (($seal[$field] ?? null) !== $order[$field]) {
                return false;
            }
        }
        try {
            return PhysicalFulfillmentData::normalizeItems($seal['items'] ?? [])
                === PhysicalFulfillmentData::normalizeItems($receipt['quantity_snapshot']);
        } catch (\InvalidArgumentException) {
            return false;
        }
    }

    private function handoff(array $out, array $order, array $events, array $evidence, CarbonImmutable $placed, CarbonImmutable $asOf, bool $complete): array
    {
        $parcels = [];
        foreach ($events as $event) {
            $snapshot = $event['snapshot'] ?? [];
            if (! is_array($snapshot) || ! array_key_exists('vendor_id', $snapshot)
                || ($snapshot['tenant_id'] ?? null) !== $order['tenant_id'] || ($snapshot['order_id'] ?? null) !== $order['order_id']
                || $snapshot['vendor_id'] !== $order['vendor_id']) {
                continue;
            }
            foreach ($snapshot['parcels'] ?? [] as $parcel) {
                if (is_int($parcel['id'] ?? null) && array_key_exists('vendor_id', $parcel) && $parcel['vendor_id'] === $order['vendor_id']) {
                    $parcels[$parcel['id']] = true;
                }
            }
        }
        $trusted = [];
        $invalid = false;
        foreach ($evidence as $row) {
            if (($row['status'] ?? 0) < ShipmentStatus::DISPATCHED->value) {
                continue;
            }
            $time = $this->time($row['occurred_at'] ?? null);
            $valid = ($row['tenant_id'] ?? null) === $order['tenant_id'] && ($row['order_id'] ?? null) === $order['order_id']
                && isset($parcels[$row['shipment_id'] ?? 0]) && is_int($row['id'] ?? null) && $row['id'] > 0
                && in_array($row['status'] ?? null, ShipmentStatus::values(), true) && is_bool($row['is_test'] ?? null)
                && is_string($row['payload_hash'] ?? null) && preg_match('/^[a-f0-9]{64}$/D', $row['payload_hash'])
                && $time !== null && $time->gte($placed) && $time->lt($asOf)
                && ($this->time($row['recorded_at'] ?? null)?->gte($time) ?? false);
            if (($row['source'] ?? null) === ShipmentEvidenceSource::AUTHENTICATED_CARRIER->value) {
                $valid = $valid && ($row['actor_type'] ?? null) === null && ($row['actor_id'] ?? null) === null;
            } elseif (($row['source'] ?? null) === ShipmentEvidenceSource::STORE_CONFIRMATION->value) {
                $valid = $valid && ($row['actor_type'] ?? null) === FulfillmentActorType::TENANT->value
                    && is_int($row['actor_id'] ?? null) && $row['actor_id'] > 0
                    && is_string($row['explanation'] ?? null) && mb_strlen(trim($row['explanation'])) >= 10
                    && mb_strlen($row['explanation']) <= 4000 && in_array($row['status'], [4, 6], true);
            } else {
                $valid = false;
            }
            if (! $valid) {
                $invalid = true;

                continue;
            }
            $trusted[] = $row;
        }
        $live = array_values(array_filter($trusted, fn ($row) => ! $row['is_test']));
        $selected = $live !== [] ? $live : $trusted;
        $contradiction = false;
        foreach (collect($selected)->groupBy('shipment_id') as $parcelRows) {
            $ranges = [];
            foreach ($parcelRows as $row) {
                $time = $this->time($row['occurred_at']);
                $ranges[$row['status']] = isset($ranges[$row['status']])
                    ? [min($ranges[$row['status']][0], $time), max($ranges[$row['status']][1], $time)] : [$time, $time];
            }
            foreach ($ranges as $earlierStatus => $earlier) {
                foreach ($ranges as $laterStatus => $later) {
                    if ($earlierStatus < $laterStatus && $earlier[1]->gt($later[0])) {
                        $contradiction = true;
                    }
                }
            }
        }
        if ($contradiction) {
            $out['coverage_complete'] = false;
            $out['handoff_state'] = 'unknown';
            $out['first_handoff_at'] = null;
            $out['reason'] = 'contradictory_handoff_evidence';

            return $out;
        }
        if ($out['state'] === 'whole' && $selected !== [] && $out['is_test'] !== ($live === [])) {
            $out['coverage_complete'] = false;
            $out['reason'] = 'physical_provenance_changed';
            $out['handoff_state'] = 'unknown';

            return $out;
        }
        $dispatch = array_filter($selected, fn ($row) => $row['status'] === ShipmentStatus::DISPATCHED->value);
        if ($selected !== []) {
            $out['handoff_state'] = 'present';
            if ($out['state'] !== 'whole') {
                $out['is_test'] = $live === [];
            }
            // An observed parcel's dispatch is not necessarily the first physical handoff.
            // Publish an exact first clock only when the original whole-order parcel set
            // is bound by its seal and each such parcel has its own explicit dispatch.
            $original = array_values(array_filter($order['receipts'] ?? [], fn ($r) => ($r['target_status'] ?? null) === 'shipped'));
            if (count($original) === 1) {
                $seals = array_values(array_filter($events, fn ($e) => ($e['action'] ?? null) === PackingManifestAction::SEALED->value
                    && ($e['manifest_id'] ?? null) === $original[0]['manifest_reference']
                    && ($e['result_revision'] ?? null) === $original[0]['manifest_revision']
                    && ($this->time($e['recorded_at'] ?? null)?->lte($this->time($original[0]['recorded_at'] ?? null)) ?? false)
                    && $this->matchesSeal($order, $original[0], $e['snapshot'] ?? null)));
                if (count($seals) === 1) {
                    $required = array_column(array_filter($seals[0]['snapshot']['parcels'] ?? [],
                        fn ($p) => array_key_exists('voided_at', $p) && $p['voided_at'] === null), 'id');
                    $times = [];
                    foreach ($required as $parcelId) {
                        $proof = array_filter($dispatch, fn ($r) => $r['shipment_id'] === $parcelId);
                        if ($proof === []) {
                            $times = [];
                            break;
                        }
                        $times[] = min(array_map(fn ($r) => $this->time($r['occurred_at']), $proof));
                    }
                    if ($times !== []) {
                        $out['first_handoff_at'] = min($times)->toIso8601String();
                    }
                }
            }
        } elseif ($out['state'] !== 'whole' && $complete && ! $invalid) {
            $checks = array_filter($order['cancellation_checks'] ?? [], fn ($row) => ($row['handoff_checked_none'] ?? false) === true
                && ($this->time($row['recorded_at'] ?? null)?->lt($asOf) ?? false)
                && ($this->time($row['occurred_at'] ?? null)?->gte($placed) ?? false)
                && ($this->time($row['occurred_at'] ?? null)?->lt($asOf) ?? false)
                && ($this->time($row['recorded_at'] ?? null)?->gte($this->time($row['occurred_at'] ?? null)) ?? false));
            if ($checks !== []) {
                $out['handoff_state'] = 'none';
            }
        }
        if ($invalid) {
            $out['coverage_complete'] = false;
            $out['reason'] ??= 'handoff_evidence_uncertain';
        }

        return $out;
    }

    private function unknown(string $reason): array
    {
        return ['state' => 'unknown', 'occurred_at' => null, 'recorded_at' => null, 'timing_source' => 'unknown',
            'first_handoff_at' => null, 'handoff_state' => 'unknown', 'is_test' => false, 'coverage_complete' => false, 'reason' => $reason];
    }

    private function time(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:?\d{2})?$/D', $value)) {
            return null;
        }
        try {
            $time = CarbonImmutable::parse($value, 'UTC');
            $errors = CarbonImmutable::getLastErrors();

            return $errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0) ? null : $time->utc();
        } catch (\Throwable) {
            return null;
        }
    }
}
