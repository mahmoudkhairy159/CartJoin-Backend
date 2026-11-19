<?php

declare(strict_types=1);

namespace Modules\Reports\App\Support;

use Carbon\CarbonImmutable;

/** Pure, allowlisted business aggregation over owner-supplied retained facts. */
final class OrderOperationsAccumulator
{
    private const ACTORS = ['vendor', 'tenant', 'platform', 'customer', 'system', 'unknown'];

    private const STATUSES = ['pending', 'confirmed', 'processing', 'shipped', 'delivered', 'cancelled', 'refund_requested', 'refunded'];

    private array $population = ['basis' => 'placed_child_orders', 'orders' => 0, 'first_party_orders' => 0, 'vendor_orders' => 0];

    private array $cancellation;

    private array $events;

    private array $lifecycle = ['basis' => 'placed_cohort', 'open' => 0, 'terminal' => 0, 'unknown' => 0, 'by_state' => []];

    private array $dispatch = ['basis' => 'placed_cohort', 'whole_order_dispatched' => 0, 'exact_time' => 0, 'unknown_time' => 0, 'known_not_whole_dispatched' => 0, 'unknown_state' => 0];

    private array $sla = ['basis' => 'accepted_vendor_commitments_due_in_period', 'due_commitments' => 0, 'cancelled_before_due' => 0, 'assessable' => 0, 'on_time' => 0, 'late_dispatched' => 0, 'overdue_without_recorded_dispatch' => 0, 'unknown' => 0, 'unmonitored_placed_orders' => []];

    private array $coverage = ['complete' => true, 'source_rollout_at' => null, 'unknown_population_or_owner' => 0, 'unknown_placement_time' => 0, 'unknown_lifecycle' => 0, 'unknown_dispatch_time' => 0, 'unknown_cancellation_time' => 0, 'unknown_provenance' => 0, 'test_excluded' => 0, 'commitment_missing_projection' => 0, 'legacy_commitment_scope_unresolved' => false];

    private array $placementSeconds = [];

    private array $confirmationSeconds = [];

    private bool $populationComplete = true;

    private bool $cancellationComplete = true;

    private bool $eventComplete = true;

    private bool $slaComplete = true;

    private bool $dispatchComplete = true;

    private array $seenPlaced = [];

    private array $seenEvents = [];

    private array $seenDue = [];

    public function __construct(private readonly ?int $tenantId, private readonly ?int $vendorId, private readonly CarbonImmutable $cutoff)
    {
        $this->cancellation = ['basis' => 'placed_cohort', 'measurement' => 'observed_as_of', 'cancelled_orders' => 0, 'not_cancelled_as_of' => 0, 'pre_confirmation_orders' => 0, 'post_confirmation_orders' => 0, 'confirmation_order_unknown' => 0, 'actor_counts' => array_fill_keys(self::ACTORS, 0)];
        $this->events = ['basis' => 'cancellation_occurred_in_period', 'count' => 0, 'actor_counts' => array_fill_keys(self::ACTORS, 0)];
    }

    public function sourceCoverage(array $input, string $population): void
    {
        if (isset($input['rollout_at'])) {
            $rollout = $this->time($input['rollout_at']);
            if ($rollout && $rollout->lt($this->cutoff)) {
                $existing = $this->time($this->coverage['source_rollout_at']);
                $this->coverage['source_rollout_at'] = (! $existing || $rollout->lt($existing) ? $rollout : $existing)->toIso8601String();
            }
        }
        if ($population === 'due') {
            $missing = $input['missing_projection'] ?? 0;
            if (! is_int($missing) || $missing < 0) {
                throw new \DomainException('Invalid commitment coverage count.');
            }
            $this->coverage['commitment_missing_projection'] += $missing;
            $this->coverage['legacy_commitment_scope_unresolved'] = $this->coverage['legacy_commitment_scope_unresolved'] || ($input['legacy_scope_unresolved'] ?? false) === true;
        }
        $sourceComplete = ($input['complete'] ?? true) === true && ! ($input['legacy_window_uncovered'] ?? false);
        $this->coverage['source_populations'][$population] ??= ['complete' => true, 'unknown_population_or_owner' => 0, 'unknown_placement_time' => 0, 'unknown_lifecycle' => 0];
        if (! $sourceComplete) {
            $this->coverage['source_populations'][$population]['complete'] = false;
            $this->coverage['complete'] = false;
            if ($population === 'placed') {
                $this->populationComplete = false;
                $this->cancellationComplete = false;
            } elseif ($population === 'events') {
                $this->eventComplete = false;
            } else {
                $this->slaComplete = false;
            }
        }
        foreach (['unknown_population_or_owner', 'unknown_placement_time', 'unknown_lifecycle'] as $key) {
            $count = $input[$key] ?? 0;
            if (! is_int($count) || $count < 0) {
                throw new \DomainException('Invalid source coverage count.');
            }
            $this->coverage['source_populations'][$population][$key] += $count;
            if ($population === 'placed') {
                $this->coverage[$key] += $count;
            }
            if ($count > 0) {
                $this->coverage['complete'] = false;
                if ($population === 'placed') {
                    $this->populationComplete = false;
                    $this->cancellationComplete = false;
                } elseif ($population === 'events') {
                    $this->eventComplete = false;
                } else {
                    $this->slaComplete = false;
                }
            }
        }
    }

    public function placed(array $row, array $physical, ?array $commitment): void
    {
        $key = $this->scope($row);
        if (isset($this->seenPlaced[$key])) {
            throw new \DomainException('Placement reader repeated an order.');
        }
        $this->seenPlaced[$key] = true;
        if ($row['is_test'] ?? false) {
            $this->coverage['test_excluded']++;

            return;
        }
        if (! ($row['coverage']['owner_proven'] ?? false) || ! ($row['coverage']['placement_proven'] ?? false)) {
            $this->coverage['unknown_population_or_owner']++;
            $this->populationComplete = false;
            $this->cancellationComplete = false;
            $this->coverage['complete'] = false;

            return;
        }
        $placed = $this->time($row['placement']['occurred_at'] ?? null);
        if (! $placed || ! $this->known($row['placement']['recorded_at'] ?? null) || $placed->gte($this->cutoff)) {
            $this->coverage['unknown_placement_time']++;
            $this->populationComplete = false;
            $this->cancellationComplete = false;
            $this->coverage['complete'] = false;

            return;
        }
        $this->population['orders']++;
        $this->population[$row['vendor_id'] === null ? 'first_party_orders' : 'vendor_orders']++;
        if (! ($row['provenance_known'] ?? false)) {
            $this->coverage['unknown_provenance']++;
            $this->cancellationComplete = false;
            $this->coverage['complete'] = false;
        }
        $stream = $this->stream($row, $placed);
        if (! $stream['complete']) {
            $this->lifecycle['unknown']++;
            $this->coverage['unknown_lifecycle']++;
            $this->coverage['complete'] = false;
            $this->cancellationComplete = false;
        } else {
            $state = $stream['state'];
            $this->lifecycle['by_state'][$state] = ($this->lifecycle['by_state'][$state] ?? 0) + 1;
            $this->lifecycle[in_array($state, ['cancelled', 'delivered', 'refunded'], true) ? 'terminal' : 'open']++;
        }
        if ($stream['cancel']) {
            $this->cancellation['cancelled_orders']++;
            $this->cancellation['actor_counts'][$stream['cancel']['actor']]++;
            if ($stream['confirmed'] && $stream['confirmed']->lte($stream['cancel']['time'])) {
                $this->cancellation['post_confirmation_orders']++;
            } elseif ($stream['complete']) {
                $this->cancellation['pre_confirmation_orders']++;
            } else {
                $this->cancellation['confirmation_order_unknown']++;
            }
        } elseif ($stream['complete']) {
            $this->cancellation['not_cancelled_as_of']++;
        }
        $this->placedPhysical($physical, $placed, $stream['confirmed']);
        $reason = $row['vendor_id'] === null ? 'first_party_no_commitment' : ($commitment['reason'] ?? 'missing_projection');
        $allowed = ['monitored', 'no_policy', 'no_acceptance', 'clock_disabled', 'no_confirmation_evidence', 'first_party_no_commitment', 'missing_projection'];
        if (! in_array($reason, $allowed, true)) {
            $reason = 'unknown_commitment';
        }
        if ($reason !== 'monitored') {
            $this->sla['unmonitored_placed_orders'][$reason] = ($this->sla['unmonitored_placed_orders'][$reason] ?? 0) + 1;
        }
    }

    public function cancellationEvent(array $row): void
    {
        $key = $this->scope($row);
        if (isset($this->seenEvents[$key])) {
            throw new \DomainException('Cancellation reader repeated an order.');
        }
        $this->seenEvents[$key] = true;
        if ($row['is_test'] ?? false) {
            return;
        }
        if (! ($row['coverage']['owner_proven'] ?? false)) {
            $this->eventComplete = false;

            return;
        }
        $stream = $this->stream($row, $this->time($row['placement']['occurred_at'] ?? null));
        if (! $stream['cancel']) {
            $this->coverage['unknown_cancellation_time']++;
            $this->eventComplete = false;
            $this->coverage['complete'] = false;

            return;
        }
        $this->events['count']++;
        $this->events['actor_counts'][$stream['cancel']['actor']]++;
        if (! ($row['provenance_known'] ?? false)) {
            $this->eventComplete = false;
        }
    }

    public function due(array $commitment, ?array $row, array $physical): void
    {
        $key = $this->scope($commitment);
        if ($commitment['vendor_id'] === null || isset($this->seenDue[$key])) {
            throw new \DomainException('Invalid/repeated accepted vendor commitment.');
        }
        $this->seenDue[$key] = true;
        if ($row && ($row['is_test'] ?? false)) {
            return;
        }
        $this->sla['due_commitments']++;
        $due = $this->time($commitment['due_at'] ?? null);
        $placed = $this->time($row['placement']['occurred_at'] ?? null);
        if (! $row || $this->scope($row) !== $key || ! $due || $due->gte($this->cutoff) || ! $this->known($commitment['recorded_at'] ?? null)
            || ! ($row['coverage']['owner_proven'] ?? false) || ! ($row['coverage']['placement_proven'] ?? false) || ! ($row['provenance_known'] ?? false)) {
            $this->unknownDue();

            return;
        }
        $stream = $this->stream($row, $placed);
        if (! $stream['complete']) {
            $this->unknownDue();

            return;
        }
        $cancel = $stream['cancel']['time'] ?? null;
        if ($cancel && $cancel->lte($due)) {
            if (($physical['handoff_state'] ?? 'unknown') === 'none' && ($physical['coverage_complete'] ?? false)) {
                $this->sla['cancelled_before_due']++;

                return;
            }
            $this->unknownDue();

            return;
        }
        $this->sla['assessable']++;
        if (($physical['is_test'] ?? false) || ! ($physical['coverage_complete'] ?? false)) {
            $this->unknownDue(false);

            return;
        }
        if (($physical['state'] ?? 'unknown') === 'whole') {
            $actual = $this->time($physical['occurred_at'] ?? null);
            if (! $actual || ! $placed || $actual->lt($placed) || ! $this->known($physical['recorded_at'] ?? null) || $actual->gte($this->cutoff)) {
                $this->unknownDue(false);

                return;
            }
            $this->sla[$actual->lte($due) ? 'on_time' : 'late_dispatched']++;
        } elseif (($physical['state'] ?? 'unknown') === 'incomplete') {
            $this->sla['overdue_without_recorded_dispatch']++;
        } else {
            $this->unknownDue(false);
        }
    }

    private function unknownDue(bool $assessable = true): void
    {
        if ($assessable) {
            $this->sla['assessable']++;
        }
        $this->sla['unknown']++;
        $this->slaComplete = false;
        $this->coverage['complete'] = false;
    }

    private function placedPhysical(array $physical, CarbonImmutable $placed, ?CarbonImmutable $confirmed): void
    {
        $state = $physical['state'] ?? 'unknown';
        $complete = ($physical['coverage_complete'] ?? false) === true;
        if (! $complete) {
            $this->dispatchComplete = false;
            $this->coverage['complete'] = false;
        }
        if (($physical['is_test'] ?? false) || $state === 'unknown') {
            $this->dispatch['unknown_state']++;
            $this->dispatchComplete = false;
            $this->coverage['complete'] = false;

            return;
        }
        if ($state === 'incomplete') {
            if ($complete) {
                $this->dispatch['known_not_whole_dispatched']++;
            } else {
                $this->dispatch['unknown_state']++;
            }

            return;
        }
        if ($state !== 'whole') {
            throw new \DomainException('Unknown dispatch state.');
        }
        // An independent original whole-order receipt remains true even when later refinement coverage is incomplete.
        $this->dispatch['whole_order_dispatched']++;
        $actual = $this->time($physical['occurred_at'] ?? null);
        $supportedClock = $complete || ($physical['timing_source'] ?? 'unknown') === 'receipt';
        if (! $supportedClock || ! $actual || ! $this->known($physical['recorded_at'] ?? null) || $actual->lt($placed) || $actual->gte($this->cutoff)) {
            $this->dispatch['unknown_time']++;
            $this->coverage['unknown_dispatch_time']++;
            $this->dispatchComplete = false;
            $this->coverage['complete'] = false;

            return;
        }
        $this->dispatch['exact_time']++;
        $this->placementSeconds[] = $this->seconds($placed, $actual);
        if ($confirmed && $confirmed->lte($actual)) {
            $this->confirmationSeconds[] = $this->seconds($confirmed, $actual);
        }
    }

    private function stream(array $row, ?CarbonImmutable $placed): array
    {
        $complete = (bool) ($row['coverage']['lifecycle_complete'] ?? false);
        $sequence = -1;
        $state = $row['placement']['initial_status'] ?? null;
        $lastTime = $placed;
        $confirmed = null;
        $cancel = null;
        if (! in_array($state, self::STATUSES, true)) {
            $complete = false;
            $state = null;
        }
        foreach ($row['lifecycle'] ?? [] as $fact) {
            $time = $this->time($fact['occurred_at'] ?? null);
            $next = $fact['status'] ?? null;
            $unknownPhysicalTime = $time === null && ($fact['physical_proven'] ?? false) === true && in_array($next, ['processing', 'shipped', 'delivered'], true);
            if (! is_int($fact['sequence'] ?? null) || $fact['sequence'] <= $sequence || ! in_array($next, self::STATUSES, true)
                || (! $time && ! $unknownPhysicalTime) || ! $this->known($fact['recorded_at'] ?? null) || ($time && $time->gte($this->cutoff)) || ($lastTime && $time && $time->lt($lastTime))
                || ($state !== null && ($fact['from_status'] ?? null) !== $state)) {
                $complete = false;

                continue;
            }
            $sequence = $fact['sequence'];
            $state = $next;
            $lastTime = $time ?? $lastTime;
            if ($next === 'confirmed' && $confirmed === null) {
                $confirmed = $time;
            }
            if ($next === 'cancelled' && $cancel === null) {
                $actor = in_array($fact['actor_kind'] ?? null, self::ACTORS, true) ? $fact['actor_kind'] : 'unknown';
                $cancel = ['time' => $time, 'actor' => $actor];
            }
        }

        return ['complete' => $complete && $state !== null, 'state' => $state, 'confirmed' => $confirmed, 'cancel' => $cancel];
    }

    private function scope(array $row): string
    {
        if (! is_int($row['tenant_id'] ?? null) || ! is_int($row['order_id'] ?? null) || $row['tenant_id'] < 1 || $row['order_id'] < 1
            || ! array_key_exists('vendor_id', $row) || ($this->tenantId !== null && $row['tenant_id'] !== $this->tenantId)
            || ($this->vendorId !== null && $row['vendor_id'] !== $this->vendorId)) {
            throw new \DomainException('Operational fact scope mismatch.');
        }

        return $row['tenant_id'].':'.$row['order_id'];
    }

    private function time(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || $value === '') {
            return null;
        }
        try {
            return CarbonImmutable::parse($value, 'UTC')->utc();
        } catch (\Throwable) {
            return null;
        }
    }

    private function known(mixed $value): bool
    {
        return ($time = $this->time($value)) !== null && $time->lt($this->cutoff);
    }

    private function seconds(CarbonImmutable $from, CarbonImmutable $to): int
    {
        $a = $from->getTimestamp() * 1000000 + (int) $from->format('u');
        $b = $to->getTimestamp() * 1000000 + (int) $to->format('u');

        return intdiv($b - $a, 1000000);
    }

    public function result(): array
    {
        $this->population['complete'] = $this->populationComplete;
        $this->population['available'] = $this->population['orders'] > 0 || ($this->coverage['source_rollout_at'] !== null && $this->populationComplete);
        $this->cancellation['available'] = $this->population['available'];
        $this->lifecycle['available'] = $this->population['available'];
        $this->lifecycle['complete'] = $this->populationComplete && $this->lifecycle['unknown'] === 0;
        $this->dispatch['available'] = $this->population['available'];
        $this->events['available'] = $this->events['count'] > 0 || ($this->coverage['source_rollout_at'] !== null && $this->eventComplete);
        $this->cancellation['complete'] = $this->cancellationComplete;
        $this->cancellation['observed_share_pct'] = OrderOperationsMath::share($this->cancellation['cancelled_orders'], $this->population['orders'], $this->cancellationComplete);
        $this->events['complete'] = $this->eventComplete;
        $this->dispatch['complete'] = $this->populationComplete && $this->dispatchComplete && $this->dispatch['unknown_state'] === 0 && $this->dispatch['unknown_time'] === 0;
        $this->dispatch['latency'] = ['duration_rounding' => 'floor_to_whole_seconds', 'placement_to_dispatch' => OrderOperationsMath::latency($this->placementSeconds), 'confirmation_to_dispatch' => OrderOperationsMath::latency($this->confirmationSeconds)];
        $this->sla['complete'] = $this->slaComplete;
        $this->sla['available'] = $this->sla['due_commitments'] > 0;
        $this->sla['reason'] = $this->sla['available'] ? null : 'no_eligible_commitment';
        $this->sla['on_time_share_pct'] = OrderOperationsMath::share($this->sla['on_time'], $this->sla['assessable'], $this->slaComplete);
        if ($this->vendorId !== null) {
            $this->population['first_party_orders'] = null;
        }

        return ['population' => $this->population, 'cancellation' => $this->cancellation, 'cancellation_event_counts' => $this->events, 'lifecycle_as_of' => $this->lifecycle,
            'dispatch' => $this->dispatch, 'sla' => $this->sla, 'coverage' => $this->coverage];
    }
}
