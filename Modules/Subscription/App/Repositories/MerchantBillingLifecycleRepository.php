<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Repositories;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Core\App\DTOs\RetainedEvidenceBatch;
use Modules\Subscription\App\Contracts\MerchantBillingLifecycleRepositoryInterface;
use Modules\Subscription\App\Enums\MerchantBillingLifecycleEpisodeKind as EpisodeKind;
use Modules\Subscription\App\Enums\MerchantBillingLifecycleEventKind as Kind;
use Modules\Subscription\App\Enums\MerchantBillingLifecycleTermKind as TermKind;
use Modules\Subscription\App\Models\MerchantBillingLifecycleEvent;
use Modules\Subscription\App\Models\SubscriptionInvoice;
use Modules\Subscription\App\Models\TenantSubscription;

final class MerchantBillingLifecycleRepository extends CustomBaseRepository implements MerchantBillingLifecycleRepositoryInterface
{
    private const PREFIX = 'merchant_billing_lifecycle_';

    public function model(): string
    {
        return MerchantBillingLifecycleEvent::class;
    }

    private function ready(): bool
    {
        return Schema::hasTable(self::PREFIX.'events');
    }

    private function now(): string
    {
        return CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.u');
    }

    private function time(CarbonImmutable $time): string
    {
        return $time->format($time->micro === 0 ? 'Y-m-d H:i:s' : 'Y-m-d H:i:s.u');
    }

    private function iso(mixed $time): ?string
    {
        return $time === null ? null : CarbonImmutable::parse($time, 'UTC')->format('Y-m-d\TH:i:s.uP');
    }

    private function snapshot(object $row): array
    {
        return json_decode($row->snapshot, true, 512, JSON_THROW_ON_ERROR);
    }

    private function key(string $value): string
    {
        return hash('sha256', $value);
    }

    private function owner(TenantSubscription $subscription): array
    {
        return ['tenant_id' => (int) $subscription->tenant_id, 'subscription_id' => (int) $subscription->id];
    }

    public function captureScopeDeletion(int $tenantId): ?array
    {
        if (! $this->ready()) {
            return null;
        }
        $terms = DB::table(self::PREFIX.'terms')->where('tenant_id', $tenantId);
        $first = (clone $terms)->min('recorded_at');
        $legacy = DB::table(self::PREFIX.'legacy')->where('tenant_id', $tenantId)->value('recorded_at');
        if ($first === null && $legacy === null) {
            return null;
        }
        $asOf = CarbonImmutable::now('UTC')->addMicrosecond();
        $episodes = [];
        foreach ($this->known('episodes', $asOf)->where('tenant_id', $tenantId)->orderBy('id')->lazyById(200) as $row) {
            if ($this->qualifies($row, $asOf)) {
                $episodes[] = ['id' => $row->id, 'tenant_scope_id' => $tenantId, 'episode_id' => $row->episode_id, 'kind' => $row->kind,
                    'is_test' => $row->is_test, 'baseline_proven' => $row->baseline_proven, 'occurred_at' => $row->occurred_at, 'recorded_at' => $row->recorded_at];
            }
        }

        return ['source_recorded_at' => $first ?? $legacy, 'is_test' => (int) ($legacy === null && ! (clone $terms)->where('is_test', 0)->exists()), 'episodes' => $episodes];
    }

    public function recordScopeDeletion(int $tenantId, array $capture, CarbonImmutable $observedAt): void
    {
        if (! Schema::hasTable(self::PREFIX.'unavailable')) {
            return;
        }
        DB::table(self::PREFIX.'unavailable')->insertOrIgnore(['tenant_scope_id' => $tenantId, 'is_test' => (int) $capture['is_test'],
            'source_recorded_at' => $capture['source_recorded_at'], 'deletion_observed_at' => $observedAt->format('Y-m-d H:i:s.u')]);
        foreach ($capture['episodes'] ?? [] as $episode) {
            DB::table(self::PREFIX.'deleted_episodes')->insertOrIgnore($episode + ['deletion_observed_at' => $observedAt->format('Y-m-d H:i:s.u')]);
        }
    }

    private function test(TenantSubscription $subscription, ?SubscriptionInvoice $invoice = null, bool $providerTest = false): bool
    {
        return $providerTest || (bool) config('subscription.merchant_lifecycle_source_is_test', false)
            || ($invoice !== null && ($invoice->is_test || ($invoice->plan_snapshot['is_test'] ?? false)
                || str_starts_with((string) $invoice->payment_reference, 'test:')))
            || ($invoice === null && (bool) $subscription->plan->is_test);
    }

    private function term(TenantSubscription $subscription, ?SubscriptionInvoice $invoice, TermKind $kind): ?object
    {
        $key = $this->key($invoice === null ? 'enroll:'.$subscription->id : 'applied:'.$invoice->id);
        $existing = DB::table(self::PREFIX.'terms')->where('source_key', $key)->first();
        if ($existing !== null) {
            return $existing;
        }
        $capture = $invoice === null ? null : DB::table(self::PREFIX.'events')->where($this->owner($subscription))->where('invoice_id', $invoice->id)->where('kind', Kind::CAPTURE_OBSERVED->value)->first();
        $positive = $invoice !== null && bccomp($invoice->total, '0', 2) > 0 && $capture !== null;
        $test = $this->test($subscription, $invoice) || ($capture !== null && (bool) $capture->is_test);
        $rollout = DB::table(self::PREFIX.'state')->where('id', 1)->value('recorded_at');
        $baseline = $rollout !== null && CarbonImmutable::parse($rollout, 'UTC')->lte(CarbonImmutable::now('UTC'))
            && ($invoice === null || DB::table(self::PREFIX.'invoice_links')->where('invoice_id', $invoice->id)->exists());
        $now = $this->now();
        $id = DB::table(self::PREFIX.'terms')->insertGetId($this->owner($subscription) + ['source_key' => $key, 'kind' => $kind->value,
            'invoice_id' => $invoice?->id, 'plan_id' => $subscription->plan_id, 'currency_code' => $invoice?->currency_code ?? $subscription->plan->currency_code,
            'amount' => $invoice?->total ?? '0.00', 'positive_capture_proven' => (int) $positive, 'is_test' => (int) $test, 'baseline_proven' => (int) $baseline,
            'terms_revision' => $subscription->terms_revision, 'period_start' => $subscription->period_starts_at->copy()->utc()->format('Y-m-d H:i:s.u'),
            'period_end' => $subscription->period_ends_at->copy()->utc()->format('Y-m-d H:i:s.u'),
            'grace_end' => $subscription->paid_grace_ends_at?->copy()->utc()->format('Y-m-d H:i:s.u'), 'occurred_at' => $now, 'recorded_at' => $now,
            'snapshot' => json_encode(['plan_version' => (int) ($invoice?->plan_snapshot['version'] ?? $subscription->plan->version), 'trial' => $invoice === null], JSON_THROW_ON_ERROR)]);

        return DB::table(self::PREFIX.'terms')->where('id', $id)->first();
    }

    public function enrolled(TenantSubscription $subscription): void
    {
        if (! $this->ready()) {
            return;
        }
        $this->term($subscription, null, TermKind::ENROLLMENT);
    }

    public function invoiceIssued(TenantSubscription $subscription, SubscriptionInvoice $invoice): void
    {
        if (! $this->ready()) {
            return;
        }
        $base = $invoice->request_snapshot;
        $term = DB::table(self::PREFIX.'terms')->where($this->owner($subscription))->orderByDesc('id')->first();
        $valid = $term !== null && (int) $term->plan_id === (int) ($base['base_plan_id'] ?? 0)
            && CarbonImmutable::parse($term->period_end, 'UTC')->equalTo(CarbonImmutable::parse($base['base_period_end'] ?? '0001-01-01', 'UTC'));
        $anchor = $valid ? DB::table(self::PREFIX.'episodes')->where($this->owner($subscription))->where('kind', EpisodeKind::RENEWAL_GAP->value)
            ->where('occurred_at', $term->period_end)->first() : null;
        DB::table(self::PREFIX.'invoice_links')->insertOrIgnore($this->owner($subscription) + ['invoice_id' => $invoice->id, 'episode_id' => $anchor?->id,
            'is_test' => (int) $this->test($subscription, $invoice), 'baseline_proven' => (int) $valid, 'recorded_at' => $this->now(),
            'snapshot' => json_encode(['kind' => $base['kind'] ?? null, 'base_term_receipt_id' => $valid ? $term->id : null,
                'base_plan_id' => $base['base_plan_id'] ?? null, 'base_period_end' => $base['base_period_end'] ?? null,
                'base_terms_revision' => $base['base_terms_revision'] ?? null], JSON_THROW_ON_ERROR)]);
    }

    private function episode(TenantSubscription $subscription, EpisodeKind $kind, ?SubscriptionInvoice $invoice, ?object $term = null): object
    {
        $source = $kind === EpisodeKind::RENEWAL_GAP ? 'boundary:'.$subscription->id.':'.$term->period_end : $kind->value.':invoice:'.$invoice->id;
        $key = $this->key($source);
        $existing = DB::table(self::PREFIX.'episodes')->where('source_key', $key)->first();
        if ($existing !== null) {
            return $existing;
        }
        $link = $invoice === null ? null : DB::table(self::PREFIX.'invoice_links')->where('invoice_id', $invoice->id)->first();
        $now = $this->now();
        $occurred = $term?->period_end ?? $now;
        $test = $term === null ? $this->test($subscription, $invoice) : (bool) $term->is_test;
        $baseline = $term === null ? ($link !== null && (bool) $link->baseline_proven) : (bool) $term->baseline_proven;
        $id = DB::table(self::PREFIX.'episodes')->insertGetId($this->owner($subscription) + ['episode_id' => (string) Str::uuid(), 'source_key' => $key, 'kind' => $kind->value,
            'invoice_id' => $invoice?->id, 'original_term_id' => $term?->id, 'is_test' => (int) $test, 'baseline_proven' => (int) $baseline,
            'occurred_at' => $occurred, 'recorded_at' => $now, 'snapshot' => json_encode(['original_period_end' => $term?->period_end,
                'original_grace_end' => $term?->grace_end], JSON_THROW_ON_ERROR)]);
        $episode = DB::table(self::PREFIX.'episodes')->where('id', $id)->first();
        $this->event($subscription, $invoice, $episode, Kind::OPENED, 'opened:'.$id, $test, $baseline, [], $occurred);

        return $episode;
    }

    private function boundEpisodes(TenantSubscription $subscription, SubscriptionInvoice $invoice): array
    {
        $link = DB::table(self::PREFIX.'invoice_links')->where($this->owner($subscription))->where('invoice_id', $invoice->id)->first();

        return DB::table(self::PREFIX.'episodes')->where($this->owner($subscription))->where(function ($q) use ($invoice, $link): void {
            $q->where('invoice_id', $invoice->id);
            if ($link?->episode_id !== null) {
                $q->orWhere('id', $link->episode_id);
            }
        })->get()->all();
    }

    private function event(TenantSubscription $subscription, ?SubscriptionInvoice $invoice, ?object $episode, Kind $kind, string $key, bool $test, bool $baseline, array $snapshot = [], ?string $occurred = null): void
    {
        $now = $this->now();
        DB::table(self::PREFIX.'events')->insertOrIgnore($this->owner($subscription) + ['invoice_id' => $invoice?->id, 'episode_id' => $episode?->id,
            'kind' => $kind->value, 'source_key' => $this->key($key), 'is_test' => (int) $test, 'baseline_proven' => (int) $baseline,
            'occurred_at' => $occurred ?? $now, 'recorded_at' => $now, 'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR)]);
    }

    public function paymentObserved(TenantSubscription $subscription, SubscriptionInvoice $invoice, bool $captured, bool $test, string $eventKey): void
    {
        if (! $this->ready()) {
            return;
        }
        $proof = DB::table('subscription_payment_events')->where('tenant_id', $subscription->tenant_id)->where('invoice_id', $invoice->id)->where('event_id', $eventKey)->where('succeeded', (int) $captured)->first();
        if ($proof === null || $proof->currency_code !== $invoice->currency_code || bccomp((string) $proof->amount, $invoice->total, 2) !== 0) {
            throw new \LogicException('Billing capture observation requires the actual matching payment producer evidence.');
        }
        $test = $this->test($subscription, $invoice, $test || $proof->provider === 'test');
        $link = DB::table(self::PREFIX.'invoice_links')->where($this->owner($subscription))->where('invoice_id', $invoice->id)->first();
        $baseline = $link !== null && (bool) $link->baseline_proven;
        $episodes = $this->boundEpisodes($subscription, $invoice);
        if (! $captured && $episodes === [] && ($invoice->request_snapshot['kind'] ?? null) === 'activation') {
            $episodes[] = $this->episode($subscription, EpisodeKind::INITIAL_PAYMENT_FAILURE, $invoice);
        }
        if ($captured) {
            $this->event($subscription, $invoice, null, Kind::CAPTURE_OBSERVED, 'capture:'.$invoice->id.':'.$eventKey, $test, $baseline,
                ['positive' => bccomp($invoice->total, '0', 2) > 0, 'currency_code' => $invoice->currency_code, 'amount' => $invoice->total]);
        }
        if ($episodes === []) {
            if (! $captured) {
                $this->event($subscription, $invoice, null, Kind::PAYMENT_FAILED, 'failure:'.$invoice->id.':'.$eventKey, $test, $baseline);
            }

            return;
        }
        foreach ($episodes as $episode) {
            $kind = $captured ? Kind::PAYMENT_RECOVERED : Kind::PAYMENT_FAILED;
            if ($captured && bccomp($invoice->total, '0', 2) <= 0) {
                continue;
            }
            $this->event($subscription, $invoice, $episode, $kind, $kind->value.':'.$episode->id.':'.$eventKey, $test, $baseline,
                ['positive' => $captured, 'currency_code' => $invoice->currency_code, 'amount' => $invoice->total]);
        }
    }

    public function termApplied(TenantSubscription $subscription, SubscriptionInvoice $invoice, bool $restored): void
    {
        if (! $this->ready()) {
            return;
        }
        $term = $this->term($subscription, $invoice, TermKind::APPLIED);
        $test = (bool) $term->is_test;
        $baseline = (bool) $term->baseline_proven;
        $episodes = $this->boundEpisodes($subscription, $invoice);
        foreach ($episodes === [] ? [null] : $episodes as $episode) {
            $suffix = $invoice->id.':'.($episode?->id ?? 'none');
            $this->event($subscription, $invoice, $episode, Kind::TERM_APPLIED, 'term:'.$suffix, $test, $baseline, ['term_receipt_id' => $term->id]);
            if ($restored) {
                $this->event($subscription, $invoice, $episode, Kind::SERVICE_RESTORED, 'restored:'.$suffix, $test, $baseline);
            }
            if (bccomp($invoice->total, '0', 2) === 0) {
                $this->event($subscription, $invoice, $episode, Kind::RESOLVED_NO_CHARGE, 'nocharge:'.$suffix, $test, $baseline);
            }
        }
        if ((bool) $term->positive_capture_proven && CarbonImmutable::parse($term->period_end, 'UTC')->gt(CarbonImmutable::parse($term->occurred_at, 'UTC'))) {
            $this->episode($subscription, EpisodeKind::RENEWAL_GAP, null, $term);
        }
    }

    public function provisioningBlocked(TenantSubscription $subscription, SubscriptionInvoice $invoice): void
    {
        if (! $this->ready()) {
            return;
        }
        $this->episode($subscription, EpisodeKind::PAID_UNPROVISIONED, $invoice);
    }

    public function cancellationIntent(TenantSubscription $subscription, bool $cancel): void
    {
        if (! $this->ready()) {
            return;
        }
        $anchor = DB::table(self::PREFIX.'episodes')->where($this->owner($subscription))->where('kind', EpisodeKind::RENEWAL_GAP->value)
            ->where('occurred_at', $subscription->period_ends_at->copy()->utc()->format('Y-m-d H:i:s.u'))->first();
        $kind = $cancel ? Kind::CANCELLATION_SCHEDULED : Kind::CANCELLATION_REVOKED;
        $this->event($subscription, null, $anchor, $kind, 'cancel:'.$subscription->id.':'.$subscription->terms_revision, $this->test($subscription), $anchor !== null,
            ['effective_at' => $subscription->period_ends_at->copy()->utc()->format('Y-m-d H:i:s.u')]);
        if ($cancel && $anchor !== null && CarbonImmutable::parse($anchor->occurred_at, 'UTC')->lte(CarbonImmutable::now('UTC'))) {
            $this->event($subscription, null, $anchor, Kind::INTENTIONAL_CANCEL, 'cancel-exit:'.$anchor->id.':'.$subscription->terms_revision, $this->test($subscription), true);
        }
    }

    public function invoiceVoided(TenantSubscription $subscription, SubscriptionInvoice $invoice): void
    {
        if (! $this->ready()) {
            return;
        }
        foreach ($this->boundEpisodes($subscription, $invoice) as $episode) {
            $this->event($subscription, $invoice, $episode, Kind::VOIDED, 'void:'.$episode->id.':'.$invoice->id, $this->test($subscription, $invoice), (bool) $episode->baseline_proven);
        }
    }

    private function known(string $table, CarbonImmutable $asOf): Builder
    {
        return DB::table(self::PREFIX.$table)->where('occurred_at', '<', $this->time($asOf))->where('recorded_at', '<', $this->time($asOf));
    }

    private function qualifies(object $episode, CarbonImmutable $asOf): bool
    {
        if ((int) $episode->kind !== EpisodeKind::RENEWAL_GAP->value) {
            return true;
        }
        $continued = $this->known('terms', $asOf)->where('tenant_id', $episode->tenant_id)->where('subscription_id', $episode->subscription_id)
            ->where('kind', TermKind::APPLIED->value)->where('period_start', '<=', $episode->occurred_at)->where('period_end', '>', $episode->occurred_at)
            ->where('occurred_at', '<=', $episode->occurred_at)->when(! (bool) $episode->is_test, fn ($q) => $q->where('is_test', 0))->exists();
        if ($continued) {
            return false;
        }
        $intent = $this->known('events', $asOf)->where('episode_id', $episode->id)
            ->whereIn('kind', [Kind::CANCELLATION_SCHEDULED->value, Kind::CANCELLATION_REVOKED->value])->where('occurred_at', '<=', $episode->occurred_at)
            ->orderByDesc('occurred_at')->orderByDesc('id')->first();

        return $intent === null || (int) $intent->kind !== Kind::CANCELLATION_SCHEDULED->value;
    }

    private function fact(?object $row): array
    {
        return ['observed' => $row !== null, 'occurred_at' => $row === null ? null : $this->iso($row->occurred_at),
            'recorded_at' => $row === null ? null : $this->iso($row->recorded_at), 'first_proven' => $row !== null && (bool) $row->baseline_proven];
    }

    private function summary(object $episode, CarbonImmutable $asOf): array
    {
        $events = fn () => $this->known('events', $asOf)->where('tenant_id', $episode->tenant_id)->where('subscription_id', $episode->subscription_id)->where('episode_id', $episode->id);
        $payment = $events()->where('kind', Kind::PAYMENT_RECOVERED->value)->where('is_test', 0)->where('baseline_proven', 1)
            ->where('occurred_at', '>=', $episode->occurred_at)->orderBy('occurred_at')->orderBy('id')->first();
        $service = $events()->where('is_test', 0)->where('kind', Kind::TERM_APPLIED->value)->where('occurred_at', '>=', $episode->occurred_at)->orderBy('occurred_at')->orderBy('id')->first();
        $exit = $events()->where('is_test', 0)->whereIn('kind', [Kind::TERM_APPLIED->value, Kind::RESOLVED_NO_CHARGE->value, Kind::VOIDED->value, Kind::INTENTIONAL_CANCEL->value])
            ->where('occurred_at', '>=', $episode->occurred_at)->orderByDesc('occurred_at')->orderByDesc('id')->first();
        $metadata = $this->snapshot($episode);
        $testResolution = ! (bool) $episode->is_test && $events()->where('is_test', 1)->whereIn('kind', [Kind::PAYMENT_RECOVERED->value, Kind::TERM_APPLIED->value])->exists();

        return ['id' => (int) $episode->id, 'tenant_id' => (int) $episode->tenant_id, 'subscription_id' => (int) $episode->subscription_id,
            'episode_id' => $episode->episode_id, 'kind' => strtolower(EpisodeKind::from((int) $episode->kind)->name),
            'base_term_receipt_id' => $episode->original_term_id === null ? null : (int) $episode->original_term_id,
            'obligation_invoice_id' => $episode->invoice_id === null ? null : (int) $episode->invoice_id,
            'original_period_end' => $this->iso($metadata['original_period_end'] ?? null), 'original_grace_end' => $this->iso($metadata['original_grace_end'] ?? null),
            'occurred_at' => $this->iso($episode->occurred_at), 'recorded_at' => $this->iso($episode->recorded_at), 'is_test' => (bool) $episode->is_test,
            'provenance_known' => true, 'baseline_proven' => (bool) $episode->baseline_proven,
            'payment_recovery' => $this->fact($payment), 'service_recovery' => $this->fact($service), 'positive_capture_proven' => $payment !== null,
            'exit_kind' => $exit === null ? null : match (Kind::from((int) $exit->kind)) {
                Kind::TERM_APPLIED => 'paid_term_applied', Kind::RESOLVED_NO_CHARGE => 'resolved_no_charge', Kind::VOIDED => 'voided', Kind::INTENTIONAL_CANCEL => 'intentional_cancel', default => null
            },
            'coverage' => ['complete' => (bool) $episode->baseline_proven && ! $testResolution, 'reason' => $testResolution ? 'test_resolution_unqualified' : ($episode->baseline_proven ? null : 'legacy_term_unproven')]];
    }

    public function episodesBatch(?int $tenantId, CarbonImmutable $from, CarbonImmutable $toExclusive, CarbonImmutable $knowledgeAsOf, int $afterId, int $limit): RetainedEvidenceBatch
    {
        $live = $this->known('episodes', $knowledgeAsOf)->when($tenantId !== null, fn ($q) => $q->where('tenant_id', $tenantId))
            ->where('occurred_at', '>=', $this->time($from))->where('occurred_at', '<', $this->time($toExclusive))->where('id', '>', $afterId)
            ->select(['id', 'tenant_id'])->selectRaw('0 as scope_unavailable');
        $deleted = DB::table(self::PREFIX.'deleted_episodes as d')->when($tenantId !== null, fn ($q) => $q->where('d.tenant_scope_id', $tenantId))
            ->where('d.occurred_at', '>=', $this->time($from))->where('d.occurred_at', '<', $this->time($toExclusive))
            ->where('d.occurred_at', '<', $this->time($knowledgeAsOf))->where('d.recorded_at', '<', $this->time($knowledgeAsOf))->where('d.id', '>', $afterId)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from(self::PREFIX.'episodes as e')->whereColumn('e.id', 'd.id'))
            ->select(['d.id', 'd.tenant_scope_id as tenant_id'])->selectRaw('1 as scope_unavailable');
        $rows = DB::query()->fromSub($live->unionAll($deleted), 'scoped_episode_ids')->orderBy('id')->limit($limit + 1)->get()->all();
        $more = count($rows) > $limit;
        $rows = array_slice($rows, 0, $limit);
        $items = [];
        foreach ($rows as $reference) {
            if ($reference->scope_unavailable) {
                $row = DB::table(self::PREFIX.'deleted_episodes')->where('tenant_scope_id', $reference->tenant_id)->where('id', $reference->id)->first();
                $items[] = ['id' => (int) $row->id, 'tenant_id' => (int) $row->tenant_scope_id, 'subscription_id' => null,
                    'episode_id' => $row->episode_id, 'kind' => strtolower(EpisodeKind::from((int) $row->kind)->name),
                    'occurred_at' => $this->iso($row->occurred_at), 'recorded_at' => $this->iso($row->recorded_at),
                    'is_test' => (bool) $row->is_test, 'provenance_known' => true, 'baseline_proven' => (bool) $row->baseline_proven,
                    'base_term_receipt_id' => null, 'obligation_invoice_id' => null, 'original_period_end' => null, 'original_grace_end' => null,
                    'payment_recovery' => $this->fact(null), 'service_recovery' => $this->fact(null), 'positive_capture_proven' => false, 'exit_kind' => null,
                    'scope_unavailable' => true, 'coverage' => ['complete' => false, 'reason' => 'source_scope_unavailable']];
            } else {
                $row = DB::table(self::PREFIX.'episodes')->where('tenant_id', $reference->tenant_id)->where('id', $reference->id)->first();
                if ($this->qualifies($row, $knowledgeAsOf)) {
                    $items[] = $this->summary($row, $knowledgeAsOf);
                }
            }
        }

        return new RetainedEvidenceBatch($items, $rows === [] ? $afterId : (int) $rows[array_key_last($rows)]->id, $more, $afterId === 0 ? $this->coverage($tenantId, $knowledgeAsOf) : []);
    }

    public function eventsBatch(?int $tenantId, CarbonImmutable $from, CarbonImmutable $toExclusive, CarbonImmutable $knowledgeAsOf, int $afterId, int $limit): RetainedEvidenceBatch
    {
        $rows = $this->known('events', $knowledgeAsOf)->when($tenantId !== null, fn ($q) => $q->where('tenant_id', $tenantId))
            ->where('kind', '<=', Kind::INTENTIONAL_CANCEL->value)->where('occurred_at', '>=', $this->time($from))->where('occurred_at', '<', $this->time($toExclusive))
            ->where('id', '>', $afterId)->orderBy('id')->limit($limit + 1)->get()->all();
        $more = count($rows) > $limit;
        $rows = array_slice($rows, 0, $limit);
        $items = [];
        foreach ($rows as $row) {
            if (in_array((int) $row->kind, [Kind::OPENED->value, Kind::PAYMENT_RECOVERED->value], true)) {
                $episode = DB::table(self::PREFIX.'episodes')->where('id', $row->episode_id)->first();
                if ($episode === null || ! $this->qualifies($episode, $knowledgeAsOf)) {
                    continue;
                }
            }
            $items[] = ['id' => (int) $row->id, 'tenant_id' => (int) $row->tenant_id, 'episode_id' => $row->episode_id,
                'kind' => strtolower(Kind::from((int) $row->kind)->name), 'occurred_at' => $this->iso($row->occurred_at), 'recorded_at' => $this->iso($row->recorded_at),
                'is_test' => (bool) $row->is_test, 'provenance_known' => true, 'coverage' => ['complete' => (bool) $row->baseline_proven, 'reason' => $row->baseline_proven ? null : 'legacy_term_unproven']];
        }

        return new RetainedEvidenceBatch($items, $rows === [] ? $afterId : (int) $rows[array_key_last($rows)]->id, $more, $afterId === 0 ? $this->coverage($tenantId, $knowledgeAsOf) : []);
    }

    private function coverage(?int $tenantId, CarbonImmutable $asOf): array
    {
        $rollout = DB::table(self::PREFIX.'state')->where('id', 1)->value('recorded_at');
        $legacy = DB::table(self::PREFIX.'legacy')->when($tenantId !== null, fn ($q) => $q->where('tenant_id', $tenantId))->where('recorded_at', '<', $this->time($asOf))->count();
        // Source may now be unavailable even for an earlier historical cutoff: no claim of historical deletion.
        $unavailable = DB::table(self::PREFIX.'unavailable')->when($tenantId !== null, fn ($q) => $q->where('tenant_scope_id', $tenantId))
            ->where('is_test', 0)->where('source_recorded_at', '<', $this->time($asOf))->count();
        $legacy += $unavailable;
        $started = $rollout !== null && CarbonImmutable::parse($rollout, 'UTC')->lt($asOf);

        return ['complete' => $started && $legacy === 0, 'source_rollout_at' => $this->iso($rollout), 'legacy_scope_unresolved' => $legacy > 0 || ! $started,
            'unknown_baseline' => $legacy, 'unknown_time' => 0, 'unknown_provenance' => 0, 'reason' => $started && $legacy === 0 ? null : 'legacy_billing_terms_unproven'];
    }
}
