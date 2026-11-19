<?php

declare(strict_types=1);

namespace Modules\Reports\App\Support;

use Carbon\CarbonImmutable;

/** Aggregate finite source summaries only; no foreign ledgers or personal data. */
final class MerchantLifecycleAccumulator
{
    public const MILESTONES = ['owner_access', 'eligible_offer', 'funded_purchase', 'complete_dispatch', 'complete_delivery', 'reconciled_statement'];

    public const EPISODES = ['renewal_gap', 'initial_payment_failure', 'paid_unprovisioned'];

    public const EVENTS = ['opened', 'payment_failed', 'payment_recovered', 'service_restored', 'term_applied', 'resolved_no_charge', 'voided', 'intentional_cancel'];

    public const SOURCES = ['businesses', 'workspaces', 'applications', 'billing_episodes', 'billing_events', 'offers', 'commerce', 'statements'];

    private array $data;

    private array $samples = [];

    private array $seen = [];

    private array $invalidPopulation = [];

    private bool $commercialActivityComplete = true;

    public function __construct(private readonly bool $vendorOnly, private readonly CarbonImmutable $cutoff)
    {
        $this->data = ['applications' => ['applicable' => ! $vendorOnly, 'basis' => 'submitted_application', 'submitted' => $vendorOnly ? null : 0,
            'provisioned' => $vendorOnly ? null : 0, 'rejected' => $vendorOnly ? null : 0, 'open' => $vendorOnly ? null : 0, 'unknown' => $vendorOnly ? null : 0, 'complete' => true],
            'businesses' => $this->population('provisioned_tenant', ! $vendorOnly), 'workspaces' => $this->population('first_approved_workspace', true),
            'activation' => ['businesses' => $this->activation(! $vendorOnly), 'workspaces' => $this->activation(true)],
            'commercial_retention' => ['businesses' => $this->retention(! $vendorOnly), 'workspaces' => $this->retention(true)],
            'billing_recovery' => ['applicable' => ! $vendorOnly, 'basis' => 'episode_opened_in_period', 'episodes' => [], 'event_counts' => [], 'complete' => true],
            'coverage' => ['complete' => true, 'sources' => [], 'unknown_baselines' => 0, 'unknown_time' => 0, 'unknown_provenance' => 0, 'test_excluded' => 0]];
        if (! $vendorOnly) {
            foreach (self::EPISODES as $kind) {
                $this->data['billing_recovery']['episodes'][$kind] = array_fill_keys(['opened', 'payment_recovered', 'service_restored', 'resolved_without_capture', 'open', 'terminal', 'unknown'], 0) + ['complete' => true];
            }
            $this->data['billing_recovery']['event_counts'] = array_fill_keys(self::EVENTS, 0);
        }
    }

    private function population(string $basis, bool $applicable): array
    {
        return ['applicable' => $applicable, 'basis' => $basis, 'count' => $applicable ? 0 : null, 'cohorts' => [], 'complete' => true];
    }

    private function activation(bool $applicable): array
    {
        $result = ['applicable' => $applicable, 'population' => $applicable ? 0 : null, 'milestones' => [], 'complete' => true];
        if ($applicable) {
            foreach (self::MILESTONES as $key) {
                $result['milestones'][$key] = ['observed' => 0, 'not_observed' => 0, 'unknown' => 0, 'not_applicable' => 0, 'proven_first' => 0, 'complete' => true,
                    'latency' => ['sample_count' => 0, 'percentile_method' => 'nearest_rank', 'duration_rounding' => 'floor_to_whole_seconds', 'p50_seconds' => null, 'p90_seconds' => null]];
            }
        }

        return $result;
    }

    private function retention(bool $applicable): array
    {
        return ['applicable' => $applicable, 'basis' => 'inception_month', 'offset_months' => 12, 'cohorts' => [], 'complete' => true];
    }

    public function coverage(string $source, array $input): void
    {
        if (! in_array($source, self::SOURCES, true)) {
            throw new \DomainException('Unknown lifecycle source.');
        }
        if ($input === []) {
            return;
        }
        if ($source === 'commerce') {
            $this->commercialActivityComplete = $this->commercialActivityComplete && ($input['activity_complete'] ?? $input['complete'] ?? false) === true;
        }
        $current = $this->data['coverage']['sources'][$source] ?? ['complete' => true, 'source_rollout_at' => null, 'legacy_scope_unresolved' => false,
            'unknown_baseline' => 0, 'unknown_time' => 0, 'unknown_provenance' => 0, 'reason' => null];
        $current['complete'] = $current['complete'] && ($input['complete'] ?? false) === true;
        $current['legacy_scope_unresolved'] = $current['legacy_scope_unresolved'] || ($input['legacy_scope_unresolved'] ?? false) === true;
        $current['source_rollout_at'] ??= $input['source_rollout_at'] ?? $input['rollout_at'] ?? null;
        foreach (['unknown_baseline', 'unknown_time', 'unknown_provenance'] as $key) {
            $count = $input[$key] ?? 0;
            if (! is_int($count) || $count < 0) {
                throw new \DomainException('Invalid lifecycle coverage count.');
            }
            $current[$key] += $count;
        }
        // Source reasons are diagnostic codes; do not leak free-text/private source payloads.
        if (($input['reason'] ?? null) !== null) {
            $current['reason'] = 'source_incomplete';
        }
        $this->data['coverage']['sources'][$source] = $current;
        if (! $current['complete'] || $current['legacy_scope_unresolved'] || $current['unknown_baseline'] > 0 || $current['unknown_time'] > 0 || $current['unknown_provenance'] > 0) {
            $this->data['coverage']['complete'] = false;
            if (in_array($source, ['businesses', 'workspaces'], true)) {
                $this->data[$source]['complete'] = false;
                $this->data['activation'][$source]['complete'] = false;
                $this->data['commercial_retention'][$source]['complete'] = false;
            } elseif ($source === 'applications') {
                $this->data['applications']['complete'] = false;
            } elseif (in_array($source, ['billing_episodes', 'billing_events'], true)) {
                $this->data['billing_recovery']['complete'] = false;
            }
        }
    }

    public function admitted(array $row, string $identity): bool
    {
        if (isset($this->seen[$identity])) {
            throw new \DomainException('Duplicate lifecycle source identity.');
        }
        $this->seen[$identity] = true;
        if (($row['is_test'] ?? false) === true) {
            $this->data['coverage']['test_excluded']++;

            return false;
        }
        if (($row['provenance_known'] ?? false) !== true) {
            $this->data['coverage']['unknown_provenance']++;
            $this->data['coverage']['complete'] = false;

            return false;
        }
        if (! $this->beforeCutoff($row['occurred_at'] ?? null) || ! $this->beforeCutoff($row['recorded_at'] ?? null)) {
            $this->data['coverage']['unknown_time']++;
            $this->data['coverage']['complete'] = false;

            return false;
        }
        if (($row['baseline_proven'] ?? true) !== true) {
            $this->data['coverage']['unknown_baselines']++;
            $this->data['coverage']['complete'] = false;
        }

        return true;
    }

    public function application(array $row): void
    {
        if ($this->vendorOnly || ! $this->admitted($row, 'application:'.($row['application_id'] ?? $row['id']))) {
            return;
        }
        $this->data['applications']['submitted']++;
        $stage = $row['stage_as_of'] ?? 'unknown';
        $key = match ($stage) {
            'provisioned' => 'provisioned', 'rejected' => 'rejected', 'submitted' => 'open', default => 'unknown'
        };
        $this->data['applications'][$key]++;
        if ($key === 'unknown' || ($row['coverage']['complete'] ?? false) !== true) {
            $this->data['applications']['complete'] = false;
            $this->data['coverage']['complete'] = false;
        }
    }

    public function merchant(string $population, array $row, array $facts, array $activityMonths, bool $activityComplete): void
    {
        if (! in_array($population, ['businesses', 'workspaces'], true) || ($this->vendorOnly && $population === 'businesses')) {
            throw new \DomainException('Invalid lifecycle population.');
        }
        $identity = $population.':'.$row['tenant_id'].':'.($row['vendor_id'] ?? 'business');
        if (! $this->admitted($row, $identity)) {
            if (($row['is_test'] ?? false) !== true) {
                $this->invalidPopulation[$population] = true;
                $this->data[$population]['complete'] = false;
                $this->data['commercial_retention'][$population]['complete'] = false;
            }

            return;
        }
        $inception = CarbonImmutable::parse($row['occurred_at'], 'UTC');
        $month = $inception->startOfMonth()->format('Y-m');
        $complete = ($row['baseline_proven'] ?? false) === true && ($row['coverage']['complete'] ?? false) === true;
        $this->data['coverage']['complete'] = $this->data['coverage']['complete'] && $complete;
        $this->data[$population]['count']++;
        $this->data[$population]['complete'] = $this->data[$population]['complete'] && $complete;
        $this->data[$population]['cohorts'][$month] ??= ['month' => $month, 'count' => 0, 'complete' => true];
        $this->data[$population]['cohorts'][$month]['count']++;
        $this->data[$population]['cohorts'][$month]['complete'] = $this->data[$population]['cohorts'][$month]['complete'] && $complete;
        $activation = &$this->data['activation'][$population];
        $activation['population']++;
        foreach (self::MILESTONES as $key) {
            $fact = $facts[$key] ?? ['state' => 'unknown'];
            $state = $fact['state'] ?? 'unknown';
            if (! in_array($state, ['observed', 'not_observed', 'unknown', 'not_applicable'], true)) {
                throw new \DomainException('Invalid lifecycle milestone state.');
            }
            $observed = $state === 'observed';
            if ($observed && ! $this->beforeCutoff($fact['recorded_at'] ?? null)) {
                $state = 'unknown';
                $observed = false;
            }
            $occurred = isset($fact['occurred_at']) ? CarbonImmutable::parse($fact['occurred_at'], 'UTC') : null;
            if ($observed && $occurred && ($occurred->lt($inception) || $occurred->gte($this->cutoff)
                || $occurred->gt(CarbonImmutable::parse($fact['recorded_at'], 'UTC')))) {
                $state = 'unknown';
                $observed = false;
            }
            $metric = &$activation['milestones'][$key];
            $metric[$state]++;
            $factComplete = $state === 'not_applicable' || ($fact['coverage_complete'] ?? $complete) === true;
            $metric['complete'] = $metric['complete'] && $factComplete && $state !== 'unknown';
            $activation['complete'] = $activation['complete'] && $metric['complete'];
            if ($observed && $occurred && ($fact['first_proven'] ?? false) === true && $complete && $factComplete) {
                $metric['proven_first']++;
                $this->samples[$population][$key][] = intdiv((int) $occurred->format('Uu') - (int) $inception->format('Uu'), 1000000);
            }
            unset($metric);
        }
        unset($activation);
        $retention = &$this->data['commercial_retention'][$population];
        $retention['complete'] = $retention['complete'] && $complete && $activityComplete;
        $retention['cohorts'][$month] ??= ['month' => $month, 'merchants' => 0, 'month_zero_active' => 0, 'complete' => true, 'cells' => []];
        $cohort = &$retention['cohorts'][$month];
        $cohort['merchants']++;
        $cohort['complete'] = $cohort['complete'] && $complete && $activityComplete;
        $active = array_fill_keys(array_unique($activityMonths), true);
        $monthZero = isset($active[$month]);
        if ($monthZero) {
            $cohort['month_zero_active']++;
        }
        for ($offset = 0; $offset < 12; $offset++) {
            $cellMonth = $inception->startOfMonth()->addMonths($offset);
            $name = $cellMonth->format('Y-m');
            $observation = $cellMonth->gte($this->cutoff) ? 'future' : ($cellMonth->addMonth()->gt($this->cutoff) ? 'partial' : 'complete');
            $cohort['cells'][$offset] ??= ['offset' => $offset, 'month' => $name, 'observation' => $observation, 'active' => $observation === 'future' ? null : 0,
                'repeat_active' => $observation === 'future' ? null : 0, 'complete' => true, 'activity_share_pct' => null, 'repeat_retention_pct' => null];
            $cell = &$cohort['cells'][$offset];
            $cell['complete'] = $cell['complete'] && $complete && $activityComplete;
            if ($observation !== 'future' && isset($active[$name])) {
                $cell['active']++;
                if ($monthZero) {
                    $cell['repeat_active']++;
                }
            }
            unset($cell);
        }
        unset($cohort, $retention);
    }

    public function episode(array $row): void
    {
        if ($this->vendorOnly || ! $this->admitted($row, 'episode:'.$row['episode_id'])) {
            return;
        }
        $kind = $row['kind'] ?? '';
        if (! in_array($kind, self::EPISODES, true)) {
            throw new \DomainException('Invalid billing episode kind.');
        }
        $metric = &$this->data['billing_recovery']['episodes'][$kind];
        $metric['opened']++;
        $payment = $this->knownFact($row['payment_recovery'] ?? [], $row['occurred_at']) && ($row['positive_capture_proven'] ?? false) === true;
        $service = $this->knownFact($row['service_recovery'] ?? [], $row['occurred_at']);
        $metric['payment_recovered'] += (int) $payment;
        $metric['service_restored'] += (int) $service;
        $exit = $row['exit_kind'] ?? null;
        if (in_array($exit, ['resolved_no_charge', 'voided', 'intentional_cancel'], true)) {
            $metric['resolved_without_capture'] += (int) ($exit === 'resolved_no_charge');
            $metric['terminal']++;
        } elseif ($exit === 'paid_term_applied') {
            $metric['terminal']++;
        } elseif ($exit === null && ($row['coverage']['complete'] ?? false) === true) {
            $metric['open']++;
        } else {
            $metric['unknown']++;
        }
        $metric['complete'] = $metric['complete'] && ($row['coverage']['complete'] ?? false) === true && $metric['unknown'] === 0;
        $this->data['billing_recovery']['complete'] = $this->data['billing_recovery']['complete'] && $metric['complete'];
        $this->data['coverage']['complete'] = $this->data['coverage']['complete'] && $metric['complete'];
        unset($metric);
    }

    public function billingEvent(array $row): void
    {
        if ($this->vendorOnly || ! $this->admitted($row, 'billing-event:'.$row['id'])) {
            return;
        }
        if (! in_array($row['kind'] ?? '', self::EVENTS, true)) {
            throw new \DomainException('Invalid billing event kind.');
        }
        $this->data['billing_recovery']['event_counts'][$row['kind']]++;
        if (($row['coverage']['complete'] ?? false) !== true) {
            $this->data['billing_recovery']['complete'] = false;
            $this->data['coverage']['complete'] = false;
        }
    }

    private function knownFact(array $fact, string $baseline): bool
    {
        if (($fact['observed'] ?? false) !== true || ! $this->beforeCutoff($fact['occurred_at'] ?? null) || ! $this->beforeCutoff($fact['recorded_at'] ?? null)) {
            return false;
        }
        $occurred = CarbonImmutable::parse($fact['occurred_at'], 'UTC');

        return $occurred->gte(CarbonImmutable::parse($baseline, 'UTC')) && $occurred->lte(CarbonImmutable::parse($fact['recorded_at'], 'UTC'));
    }

    private function beforeCutoff(mixed $time): bool
    {
        return is_string($time) && CarbonImmutable::parse($time, 'UTC')->lt($this->cutoff);
    }

    private function retentionSourcesComplete(string $population): bool
    {
        if (! $this->commercialActivityComplete) {
            return false;
        }
        foreach ([$population] as $source) {
            $coverage = $this->data['coverage']['sources'][$source] ?? null;
            if ($coverage !== null && (! $coverage['complete'] || $coverage['legacy_scope_unresolved'] || $coverage['unknown_baseline'] > 0 || $coverage['unknown_time'] > 0 || $coverage['unknown_provenance'] > 0)) {
                return false;
            }
        }

        return true;
    }

    public function result(): array
    {
        foreach (['businesses', 'workspaces'] as $population) {
            ksort($this->data[$population]['cohorts']);
            $this->data[$population]['cohorts'] = array_values($this->data[$population]['cohorts']);
            foreach ($this->data['activation'][$population]['milestones'] as $key => &$metric) {
                $samples = $this->samples[$population][$key] ?? [];
                sort($samples, SORT_NUMERIC);
                $count = count($samples);
                $metric['latency']['sample_count'] = $count;
                $metric['latency']['p50_seconds'] = $count ? $samples[intdiv($count * 50 + 99, 100) - 1] : null;
                $metric['latency']['p90_seconds'] = $count ? $samples[intdiv($count * 90 + 99, 100) - 1] : null;
            }
            unset($metric);
            ksort($this->data['commercial_retention'][$population]['cohorts']);
            foreach ($this->data['commercial_retention'][$population]['cohorts'] as &$cohort) {
                foreach ($cohort['cells'] as &$cell) {
                    if ($cell['observation'] === 'complete' && $cell['complete'] && $cohort['complete'] && ! isset($this->invalidPopulation[$population]) && $this->retentionSourcesComplete($population)) {
                        $cell['activity_share_pct'] = OrderOperationsMath::share($cell['active'], $cohort['merchants']);
                        $cell['repeat_retention_pct'] = OrderOperationsMath::share($cell['repeat_active'], $cohort['month_zero_active']);
                    }
                }
                unset($cell);
            }
            unset($cohort);
            $this->data['commercial_retention'][$population]['cohorts'] = array_values($this->data['commercial_retention'][$population]['cohorts']);
        }

        return $this->data;
    }
}
