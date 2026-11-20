<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Services;

use Carbon\CarbonImmutable;
use Modules\Shipping\App\Contracts\FulfillmentEvidenceEvaluatorInterface;
use Modules\Shipping\App\DTOs\FulfillmentAssessment;
use Modules\Shipping\App\Enums\FulfillmentActorType;
use Modules\Shipping\App\Enums\PackingManifestState;
use Modules\Shipping\App\Enums\ShipmentEvidenceSource;
use Modules\Shipping\App\Enums\ShipmentStatus;

/** Pure qualification policy; callers must read fresh scoped data under the store/order locks. */
final class FulfillmentEvidenceEvaluator implements FulfillmentEvidenceEvaluatorInterface
{
    public function assess(array $snapshot, array $manifest, array $evidence, CarbonImmutable $asOf): FulfillmentAssessment
    {
        $proof = $this->hash([$snapshot, $manifest, $this->sorted($evidence, 'id')]);
        $blocked = fn (string $reason): FulfillmentAssessment => new FulfillmentAssessment(
            false, false, false, false, null, null, [], [$reason], $proof,
        );
        if (($manifest['status'] ?? null) !== PackingManifestState::SEALED->value
            || ! $this->positive($manifest['id'] ?? null)
            || ! $this->positive($manifest['revision'] ?? null)
            || $manifest['revision'] !== ($manifest['sealed_revision'] ?? null)
            || ! is_string($manifest['sealed_fingerprint'] ?? null)
            || ! preg_match('/^[a-f0-9]{64}$/D', $manifest['sealed_fingerprint'])
            || ! is_array($manifest['sealed_snapshot'] ?? null)) {
            return $blocked('packing_not_sealed');
        }
        $seal = $manifest['sealed_snapshot'];
        if (! $this->positive($snapshot['tenant_id'] ?? null) || ! $this->positive($snapshot['order_id'] ?? null)
            || ! array_key_exists('vendor_id', $snapshot)
            || ($snapshot['vendor_id'] !== null && ! $this->positive($snapshot['vendor_id']))) {
            return $blocked('ownership_mismatch');
        }
        foreach (['tenant_id', 'order_id', 'vendor_id'] as $key) {
            if (! array_key_exists($key, $seal) || $seal[$key] !== $snapshot[$key]) {
                return $blocked('ownership_mismatch');
            }
        }
        if (($manifest['tenant_id'] ?? null) !== $snapshot['tenant_id']
            || ($manifest['order_id'] ?? null) !== $snapshot['order_id']) {
            return $blocked('ownership_mismatch');
        }
        $items = $snapshot['items'] ?? [];
        $parcels = $snapshot['parcels'] ?? [];
        $rows = $snapshot['allocations'] ?? [];
        if (! is_array($items) || ! is_array($parcels) || ! is_array($rows) || $items === [] || $parcels === []) {
            return $blocked('allocation_incomplete');
        }
        $required = [];
        foreach ($items as $item) {
            if (! $this->positive($item['id'] ?? null) || isset($required[$item['id']])
                || ! array_key_exists('vendor_id', $item) || $item['vendor_id'] !== $snapshot['vendor_id']
                || ! $this->positive($item['quantity'] ?? null) || ! is_int($item['refunded_quantity'] ?? null)
                || $item['refunded_quantity'] < 0 || $item['refunded_quantity'] > $item['quantity']
                || ($item['required_quantity'] ?? null) !== $item['quantity'] - $item['refunded_quantity']) {
                return $blocked('allocation_incomplete');
            }
            $required[$item['id']] = $item['required_quantity'];
        }
        $active = [];
        $all = [];
        foreach ($parcels as $parcel) {
            if (! $this->positive($parcel['id'] ?? null) || isset($all[$parcel['id']])
                || ! array_key_exists('vendor_id', $parcel) || $parcel['vendor_id'] !== $snapshot['vendor_id']
                || ! array_key_exists('voided_at', $parcel)) {
                return $blocked('ownership_mismatch');
            }
            $all[$parcel['id']] = $parcel;
            if ($parcel['voided_at'] === null) {
                $active[$parcel['id']] = 0;
            }
        }
        if ($active === [] || array_sum($required) < 1) {
            return $blocked('allocation_incomplete');
        }
        $assigned = array_fill_keys(array_keys($required), 0);
        $seen = [];
        foreach ($rows as $row) {
            if (! $this->positive($row['shipment_id'] ?? null) || ! $this->positive($row['order_item_id'] ?? null)
                || ! $this->positive($row['quantity'] ?? null) || ! isset($active[$row['shipment_id']])
                || ! array_key_exists($row['order_item_id'], $required)) {
                return $blocked('allocation_incomplete');
            }
            $key = $row['shipment_id'].':'.$row['order_item_id'];
            if (isset($seen[$key])) {
                return $blocked('allocation_incomplete');
            }
            $seen[$key] = true;
            $assigned[$row['order_item_id']] += $row['quantity'];
            $active[$row['shipment_id']] += $row['quantity'];
        }
        if ($assigned !== $required || in_array(0, $active, true)) {
            return $blocked('allocation_incomplete');
        }
        // Status, tracking and handoff times may evolve after sealing. Frozen quantities and
        // the selected parcel set may not. JSON object key order is immaterial (including MySQL JSON).
        if ($this->identities($items, ['id', 'vendor_id', 'quantity', 'refunded_quantity', 'required_quantity'])
                !== $this->identities($seal['items'] ?? [], ['id', 'vendor_id', 'quantity', 'refunded_quantity', 'required_quantity'])
            || $this->identities($rows, ['shipment_id', 'order_item_id', 'quantity'])
                !== $this->identities($seal['allocations'] ?? [], ['shipment_id', 'order_item_id', 'quantity'])
            || $this->activeIdentities($parcels) !== $this->activeIdentities($seal['parcels'] ?? [])) {
            return $blocked('packing_changed');
        }
        $trusted = [];
        $ids = [];
        $orderedAt = $this->absoluteTime($snapshot['ordered_at'] ?? null);
        foreach ($evidence as $observation) {
            if (($observation['tenant_id'] ?? null) !== $snapshot['tenant_id']
                || ($observation['order_id'] ?? null) !== $snapshot['order_id']
                || ! isset($all[$observation['shipment_id'] ?? 0])) {
                return $blocked('ownership_mismatch');
            }
            if (! in_array($observation['source'] ?? null, [ShipmentEvidenceSource::AUTHENTICATED_CARRIER->value,
                ShipmentEvidenceSource::STORE_CONFIRMATION->value], true)) {
                continue;
            }
            if (! $this->positive($observation['id'] ?? null) || isset($ids[$observation['id']])
                || ! is_bool($observation['is_test'] ?? null)
                || ! in_array($observation['status'] ?? null, ShipmentStatus::values(), true)
                || ! is_string($observation['payload_hash'] ?? null)
                || ! preg_match('/^[a-f0-9]{64}$/D', $observation['payload_hash'])) {
                return $blocked('invalid_evidence');
            }
            $ids[$observation['id']] = true;
            if ($observation['status'] < ShipmentStatus::DISPATCHED->value) {
                continue;
            }
            if (! isset($active[$observation['shipment_id']])) {
                return $blocked('voided_handoff');
            }
            $occurred = $this->absoluteTime($observation['occurred_at'] ?? null);
            if ($occurred === null || $orderedAt === null || $occurred->lessThan($orderedAt) || $occurred->greaterThan($asOf)) {
                return $blocked('invalid_evidence_time');
            }
            if ($observation['source'] === ShipmentEvidenceSource::AUTHENTICATED_CARRIER->value
                && (($observation['actor_type'] ?? null) !== null || ($observation['actor_id'] ?? null) !== null)) {
                return $blocked('invalid_carrier_attribution');
            }
            if ($observation['source'] === ShipmentEvidenceSource::STORE_CONFIRMATION->value
                && (($observation['actor_type'] ?? null) !== FulfillmentActorType::TENANT->value
                    || ! $this->positive($observation['actor_id'] ?? null)
                    || ! is_string($observation['explanation'] ?? null)
                    || mb_strlen(trim($observation['explanation'])) < 10 || mb_strlen($observation['explanation']) > 4000
                || ! in_array($observation['status'], [ShipmentStatus::DISPATCHED->value, ShipmentStatus::DELIVERED->value, ShipmentStatus::RETURNED->value], true))) {
                return $blocked('invalid_store_confirmation');
            }
            $trusted[] = [...$observation, 'time' => $occurred];
        }
        // A test callback must never complete missing live quantities. Once live physical
        // evidence exists, only live observations contribute to the whole-order assessment.
        $live = array_filter($trusted, fn ($row) => ! $row['is_test']);
        $test = $trusted !== [] && $live === [];
        $selected = $this->sorted(array_values($live !== [] ? $live : $trusted), 'id');
        $byParcel = [];
        foreach ($selected as $row) {
            $byParcel[$row['shipment_id']][] = $row;
        }
        $progress = [];
        foreach ($active as $id => $quantity) {
            $observations = $byParcel[$id] ?? [];
            $ranges = [];
            foreach ($observations as $row) {
                $ranges[$row['status']] = [
                    'first' => isset($ranges[$row['status']]) ? min($ranges[$row['status']]['first'], $row['time']) : $row['time'],
                    'last' => isset($ranges[$row['status']]) ? max($ranges[$row['status']]['last'], $row['time']) : $row['time'],
                ];
            }
            foreach ($ranges as $earlierStatus => $earlier) {
                foreach ($ranges as $laterStatus => $later) {
                    if ($earlierStatus < $laterStatus && $earlier['last']->greaterThan($later['first'])) {
                        return new FulfillmentAssessment(true, false, false, $test, null, null, [], ['contradictory_evidence'], $proof);
                    }
                }
            }
            $dispatch = $this->firstTime($observations, ShipmentStatus::DISPATCHED);
            $delivery = $this->firstTime($observations, ShipmentStatus::DELIVERED);
            $returned = $this->firstTime($observations, ShipmentStatus::RETURNED);
            $progress[] = ['shipment_id' => $id, 'quantity' => $quantity,
                'dispatched' => $observations !== [], 'delivered' => $delivery !== null,
                'dispatched_at' => $dispatch, 'delivered_at' => $delivery,
                'returned_to_sender' => $returned !== null,
                'evidence_ids' => array_values(array_column($observations, 'id'))];
        }
        $dispatched = ! in_array(false, array_column($progress, 'dispatched'), true);
        $delivered = ! in_array(false, array_column($progress, 'delivered'), true);

        return new FulfillmentAssessment(true, $dispatched, $delivered, $test,
            $dispatched && ! in_array(null, array_column($progress, 'dispatched_at'), true)
                ? max(array_column($progress, 'dispatched_at')) : null,
            $delivered ? max(array_column($progress, 'delivered_at')) : null,
            $progress, [], $proof);
    }

    private function firstTime(array $rows, ShipmentStatus $status): ?CarbonImmutable
    {
        $times = array_column(array_filter($rows, fn ($row) => $row['status'] === $status->value), 'time');

        return $times === [] ? null : min($times);
    }

    private function absoluteTime(mixed $value): ?CarbonImmutable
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

    private function positive(mixed $value): bool
    {
        return is_int($value) && $value > 0;
    }

    private function activeIdentities(array $rows): string
    {
        return $this->identities(array_filter($rows, fn ($row) => array_key_exists('voided_at', $row) && $row['voided_at'] === null), ['id', 'vendor_id']);
    }

    private function identities(array $rows, array $keys): string
    {
        $rows = array_map(fn ($row) => array_map(fn ($key) => array_key_exists($key, $row) ? $row[$key] : ['missing' => true], $keys), $rows);
        usort($rows, fn ($a, $b) => $a <=> $b);

        return $this->hash(array_values($rows));
    }

    private function sorted(array $rows, string $key): array
    {
        usort($rows, fn ($a, $b) => ($a[$key] ?? 0) <=> ($b[$key] ?? 0));

        return $rows;
    }

    private function hash(array $value): string
    {
        $canonical = function (array $data) use (&$canonical): array {
            if (! array_is_list($data)) {
                ksort($data);
            }
            foreach ($data as &$item) {
                if (is_array($item)) {
                    $item = $canonical($item);
                }
            }

            return $data;
        };

        return hash('sha256', json_encode($canonical($value), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
