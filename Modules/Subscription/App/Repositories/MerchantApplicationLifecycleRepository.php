<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Repositories;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Subscription\App\Contracts\MerchantApplicationLifecycleRepositoryInterface;
use Modules\Subscription\App\Enums\MerchantApplicationEventKind as Kind;
use Modules\Subscription\App\Models\MerchantApplication;
use Modules\Subscription\App\Models\MerchantApplicationLifecycleEvent;
use Modules\Tenant\App\Enums\CommerceMode;

final class MerchantApplicationLifecycleRepository extends CustomBaseRepository implements MerchantApplicationLifecycleRepositoryInterface
{
    public function model(): string
    {
        return MerchantApplicationLifecycleEvent::class;
    }

    public function submitted(MerchantApplication $application): void
    {
        $this->append($application, Kind::SUBMITTED);
    }

    public function rejected(MerchantApplication $application): void
    {
        $this->append($application, Kind::REJECTED);
    }

    public function provisioned(MerchantApplication $application): void
    {
        $this->append($application, Kind::PROVISIONED);
    }

    private function append(MerchantApplication $application, Kind $kind): void
    {
        if (! Schema::hasTable('merchant_application_lifecycle_events')) {
            return;
        }
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('Application observations belong to the actual producer transaction.');
        }
        $now = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.u');
        DB::table('merchant_application_lifecycle_events')->insertOrIgnore(['application_id' => $application->id,
            'kind' => $kind->value, 'tenant_id' => $kind === Kind::PROVISIONED ? $application->tenant_id : null,
            'requested_mode' => $kind === Kind::SUBMITTED ? $application->requested_mode : null,
            'requested_plan_id' => $kind === Kind::SUBMITTED ? ($application->requestedOffer()['plan_id'] ?? null) : null,
            'approved_plan_id' => $kind === Kind::PROVISIONED ? $application->plan_id : null,
            'is_test' => (int) config('subscription.merchant_lifecycle_source_is_test', false), 'occurred_at' => $now, 'recorded_at' => $now]);
    }

    private function known(CarbonImmutable $asOf): Builder
    {
        return DB::table('merchant_application_lifecycle_events as e')->where('e.recorded_at', '<', $this->time($asOf))
            ->where('e.occurred_at', '<', $this->time($asOf));
    }

    public function batch(?int $tenantId, CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $asOf, int $afterId, int $limit): array
    {
        return $this->known($asOf)->where('e.kind', Kind::SUBMITTED->value)->where('e.id', '>', $afterId)
            ->where('e.occurred_at', '>=', $this->time($from))->where('e.occurred_at', '<', $this->time($to))
            ->when($tenantId !== null, fn ($q) => $q->whereExists(fn ($binding) => $binding->selectRaw('1')
                ->from('merchant_application_lifecycle_events as bound')->whereColumn('bound.application_id', 'e.application_id')
                ->where('bound.kind', Kind::PROVISIONED->value)->where('bound.tenant_id', $tenantId)
                ->where('bound.occurred_at', '<', $this->time($asOf))->where('bound.recorded_at', '<', $this->time($asOf))))
            ->orderBy('e.id')->limit($limit + 1)->get(['e.id', 'e.application_id'])->all();
    }

    public function summaries(array $applicationIds, CarbonImmutable $asOf): array
    {
        $result = [];
        foreach ($applicationIds as $id) {
            $q = fn () => $this->known($asOf)->where('e.application_id', $id);
            $submitted = $q()->where('e.kind', Kind::SUBMITTED->value)->first();
            if ($submitted === null) {
                continue;
            }
            $provisioned = $q()->where('e.kind', Kind::PROVISIONED->value)->first();
            $rejected = $q()->where('e.kind', Kind::REJECTED->value)->first();
            $latest = $q()->orderByDesc('e.id')->first();
            $consistent = ! ($provisioned !== null && $rejected !== null);
            foreach ([$provisioned, $rejected] as $advanced) {
                if ($advanced !== null && (CarbonImmutable::parse($advanced->occurred_at, 'UTC')->lt(CarbonImmutable::parse($submitted->occurred_at, 'UTC'))
                    || CarbonImmutable::parse($advanced->recorded_at, 'UTC')->lt(CarbonImmutable::parse($submitted->recorded_at, 'UTC'))
                    || CarbonImmutable::parse($advanced->occurred_at, 'UTC')->gt(CarbonImmutable::parse($advanced->recorded_at, 'UTC')))) {
                    $consistent = false;
                }
            }
            $result[(int) $id] = ['id' => (int) $submitted->id, 'application_id' => (int) $id,
                'tenant_id' => $provisioned === null ? null : (int) $provisioned->tenant_id,
                'occurred_at' => $this->iso($submitted->occurred_at), 'recorded_at' => $this->iso($submitted->recorded_at),
                'requested_mode' => strtolower(CommerceMode::from((int) $submitted->requested_mode)->name),
                'requested_plan_id' => $submitted->requested_plan_id === null ? null : (int) $submitted->requested_plan_id,
                'approved_plan_id' => $provisioned === null || $provisioned->approved_plan_id === null ? null : (int) $provisioned->approved_plan_id,
                'stage_as_of' => $consistent ? strtolower(Kind::from((int) $latest->kind)->name) : 'unknown',
                'provisioned' => $this->fact($provisioned, $consistent), 'rejected' => $this->fact($rejected, $consistent),
                'is_test' => (bool) $submitted->is_test, 'provenance_known' => true, 'baseline_proven' => true,
                'coverage' => ['complete' => $consistent, 'reason' => $consistent ? null : 'contradictory_application_observations']];
        }

        return $result;
    }

    public function coverage(?int $tenantId, CarbonImmutable $asOf, ?CarbonImmutable $from = null): array
    {
        $rollout = DB::table('merchant_application_source_state')->where('id', 1)->value('recorded_at');
        $legacy = DB::table('merchant_application_legacy')->where('recorded_at', '<', $this->time($asOf))->count();
        $started = $rollout !== null && CarbonImmutable::parse($rollout, 'UTC')->lt($asOf);
        $beforeRollout = $from !== null && ($rollout === null || $from->lt(CarbonImmutable::parse($rollout, 'UTC')));

        return ['complete' => $started && ! $beforeRollout && $legacy === 0, 'source_rollout_at' => $this->iso($rollout),
            'legacy_scope_unresolved' => $legacy > 0 || ! $started || $beforeRollout, 'unknown_baseline' => $tenantId === null ? $legacy : 0,
            'unknown_time' => 0, 'unknown_provenance' => 0, 'reason' => $started && ! $beforeRollout && $legacy === 0 ? null : 'legacy_application_scope_unproven'];
    }

    private function fact(?object $row, bool $proven): array
    {
        return ['observed' => $row !== null && $proven, 'occurred_at' => $proven ? $this->iso($row?->occurred_at) : null,
            'recorded_at' => $proven ? $this->iso($row?->recorded_at) : null, 'first_proven' => $row !== null && $proven];
    }

    private function time(CarbonImmutable $time): string
    {
        return $time->utc()->format($time->micro === 0 ? 'Y-m-d H:i:s' : 'Y-m-d H:i:s.u');
    }

    private function iso(?string $time): ?string
    {
        return $time === null ? null : CarbonImmutable::parse($time, 'UTC')->format('Y-m-d\TH:i:s.uP');
    }
}
