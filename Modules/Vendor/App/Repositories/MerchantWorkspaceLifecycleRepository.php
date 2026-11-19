<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Repositories;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Vendor\App\Contracts\MerchantWorkspaceLifecycleRepositoryInterface;
use Modules\Vendor\App\Enums\MerchantWorkspaceEventKind as Kind;
use Modules\Vendor\App\Models\MerchantWorkspaceEvent;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Support\MerchantWorkspaceDeletionBuffer;

final class MerchantWorkspaceLifecycleRepository extends CustomBaseRepository implements MerchantWorkspaceLifecycleRepositoryInterface
{
    public function model(): string
    {
        return MerchantWorkspaceEvent::class;
    }

    public function joined(TenantVendor $association, bool $initialStatusProven = false): void
    {
        $baseline = $association->first_approved_at === null && ($initialStatusProven || $association->status->name === 'PENDING');
        $this->append($association, Kind::JOINED, 'joined:'.$association->id, ['baseline_proven' => (int) $baseline]);
        if ($initialStatusProven && $association->first_approved_at === null) {
            $this->append($association, Kind::BASELINE_PROVEN, 'baseline:'.$association->id);
        }
        if ($initialStatusProven || $association->status->name === 'PENDING') {
            $this->statusChanged($association, 'initial-status:'.$association->id);
        }
    }

    public function statusChanged(TenantVendor $association, string $sourceKey): void
    {
        $kind = Kind::fromWire(strtolower($association->status->name));
        $this->append($association, $kind, $sourceKey);
    }

    private function append(TenantVendor $association, Kind $kind, string $sourceKey, array $extra = []): void
    {
        if (! Schema::hasTable('vendor_merchant_events') || ! Schema::hasTable('deleted_vendor_merchant_inceptions')) {
            return;
        }
        $now = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.u');
        DB::table('vendor_merchant_events')->insertOrIgnore(['tenant_id' => $association->tenant_id,
            'vendor_id' => $association->vendor_id, 'association_id' => $association->id,
            'kind' => $kind->value, 'source_key' => hash('sha256', $sourceKey),
            'is_test' => (int) config('vendor.merchant_lifecycle_source_is_test', false), 'occurred_at' => $now, 'recorded_at' => $now, ...$extra]);
    }

    private function known(?int $tenantId, ?int $vendorId, CarbonImmutable $asOf): Builder
    {
        return DB::table('vendor_merchant_events as e')->when($tenantId !== null, fn ($q) => $q->where('e.tenant_id', $tenantId))
            ->when($vendorId !== null, fn ($q) => $q->where('e.vendor_id', $vendorId))
            ->where('e.recorded_at', '<', $this->time($asOf))->where('e.occurred_at', '<', $this->time($asOf));
    }

    public function deletingTenant(int $tenantId, CarbonImmutable $observedAt): void
    {
        if (! Schema::hasTable('vendor_merchant_events') || ! Schema::hasTable('deleted_vendor_merchant_inceptions')) {
            return;
        }
        $now = $observedAt->utc()->format('Y-m-d H:i:s.u');
        $firsts = DB::table('vendor_merchant_events as e')->where('e.tenant_id', $tenantId)->where('e.kind', Kind::APPROVED->value)
            ->where('e.recorded_at', '<=', $now)->where('e.occurred_at', '<=', $now)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('vendor_merchant_events as prior')
                ->whereColumn('prior.tenant_id', 'e.tenant_id')->whereColumn('prior.vendor_id', 'e.vendor_id')
                ->where('prior.kind', Kind::APPROVED->value)->whereColumn('prior.id', '<', 'e.id')
                ->where('prior.recorded_at', '<=', $now)->where('prior.occurred_at', '<=', $now))
            ->orderBy('e.id')->lazyById(200, 'e.id', 'id');
        $pending = [];
        foreach ($firsts as $first) {
            $originalJoin = DB::table('vendor_merchant_events')->where('tenant_id', $tenantId)->where('vendor_id', $first->vendor_id)
                ->where('kind', Kind::JOINED->value)->where('id', '<', $first->id)->where('occurred_at', '<=', $first->occurred_at)->orderBy('id')->first();
            $attested = $originalJoin !== null && DB::table('vendor_merchant_events')->where('tenant_id', $tenantId)->where('vendor_id', $first->vendor_id)
                ->where('association_id', $originalJoin->association_id)->where('kind', Kind::BASELINE_PROVEN->value)->where('id', '<', $first->id)->exists();
            $joined = $originalJoin !== null && ($originalJoin->baseline_proven || $attested);
            $legacy = DB::table('vendor_merchant_legacy_scopes')->where('tenant_id', $tenantId)->where('vendor_id', $first->vendor_id)->exists();
            $pending[] = ['id' => $first->id, 'tenant_scope_id' => $tenantId,
                'vendor_scope_id' => $first->vendor_id, 'association_id' => $first->association_id,
                'is_test' => $first->is_test, 'provenance_known' => 1, 'baseline_proven' => (int) ($joined && ! $legacy),
                'occurred_at' => $first->occurred_at, 'recorded_at' => $first->recorded_at, 'deletion_observed_at' => $now];
        }
        foreach (DB::table('vendor_merchant_events as joined')->where('joined.tenant_id', $tenantId)->where('joined.kind', Kind::JOINED->value)
            ->where('joined.baseline_proven', 0)->where('joined.recorded_at', '<=', $now)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('vendor_merchant_events as approved')
                ->whereColumn('approved.tenant_id', 'joined.tenant_id')->whereColumn('approved.vendor_id', 'joined.vendor_id')
                ->whereIn('approved.kind', [Kind::APPROVED->value, Kind::BASELINE_PROVEN->value]))->orderBy('joined.id')->lazyById(200, 'joined.id', 'id') as $unknown) {
            $pending[] = ['id' => $unknown->id, 'tenant_scope_id' => $tenantId, 'vendor_scope_id' => $unknown->vendor_id,
                'association_id' => $unknown->association_id, 'is_test' => $unknown->is_test, 'provenance_known' => 1,
                'baseline_proven' => 0, 'occurred_at' => $unknown->occurred_at, 'recorded_at' => $unknown->recorded_at,
                'deletion_observed_at' => $now];
        }
        app(MerchantWorkspaceDeletionBuffer::class)->remember($tenantId, $pending);
    }

    public function deletedTenant(int $tenantId, CarbonImmutable $observedAt): void
    {
        foreach (app(MerchantWorkspaceDeletionBuffer::class)->take($tenantId) as $record) {
            $record['deletion_observed_at'] = $observedAt->utc()->format('Y-m-d H:i:s.u');
            DB::table('deleted_vendor_merchant_inceptions')->insertOrIgnore($record);
        }
    }

    public function batch(?int $tenantId, ?int $vendorId, CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $asOf, int $afterId, int $limit): array
    {
        $live = $this->known($tenantId, $vendorId, $asOf)->where('e.kind', Kind::APPROVED->value)->where('e.id', '>', $afterId)
            ->where('e.occurred_at', '>=', $this->time($from))->where('e.occurred_at', '<', $this->time($to))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('vendor_merchant_legacy_scopes as legacy')
                ->whereColumn('legacy.tenant_id', 'e.tenant_id')->whereColumn('legacy.vendor_id', 'e.vendor_id'))
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('vendor_merchant_events as joined')
                ->whereColumn('joined.tenant_id', 'e.tenant_id')->whereColumn('joined.vendor_id', 'e.vendor_id')
                ->where('joined.kind', Kind::JOINED->value)->whereColumn('joined.id', '<', 'e.id')
                ->whereColumn('joined.occurred_at', '<=', 'e.occurred_at')->where('joined.recorded_at', '<', $this->time($asOf))
                ->whereNotExists(fn ($prior) => $prior->selectRaw('1')->from('vendor_merchant_events as prior_join')
                    ->whereColumn('prior_join.tenant_id', 'joined.tenant_id')->whereColumn('prior_join.vendor_id', 'joined.vendor_id')
                    ->where('prior_join.kind', Kind::JOINED->value)->whereColumn('prior_join.id', '<', 'joined.id')
                    ->where('prior_join.recorded_at', '<', $this->time($asOf))->where('prior_join.occurred_at', '<', $this->time($asOf)))
                ->where(fn ($proof) => $proof->where('joined.baseline_proven', 1)->orWhereExists(fn ($attested) => $attested->selectRaw('1')
                    ->from('vendor_merchant_events as attested')->whereColumn('attested.tenant_id', 'joined.tenant_id')
                    ->whereColumn('attested.vendor_id', 'joined.vendor_id')->whereColumn('attested.association_id', 'joined.association_id')
                    ->where('attested.kind', Kind::BASELINE_PROVEN->value)->whereColumn('attested.id', '<', 'e.id')
                    ->where('attested.recorded_at', '<', $this->time($asOf))->where('attested.occurred_at', '<', $this->time($asOf)))))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('vendor_merchant_events as prior')
                ->whereColumn('prior.tenant_id', 'e.tenant_id')->whereColumn('prior.vendor_id', 'e.vendor_id')
                ->where('prior.kind', Kind::APPROVED->value)->whereColumn('prior.id', '<', 'e.id')
                ->where('prior.recorded_at', '<', $this->time($asOf))->where('prior.occurred_at', '<', $this->time($asOf)))
            ->select(['e.id', 'e.tenant_id', 'e.vendor_id']);
        $deleted = DB::table('deleted_vendor_merchant_inceptions as d')
            ->when($tenantId !== null, fn ($q) => $q->where('d.tenant_scope_id', $tenantId))
            ->when($vendorId !== null, fn ($q) => $q->where('d.vendor_scope_id', $vendorId))
            ->where('d.id', '>', $afterId)->where('d.occurred_at', '>=', $this->time($from))->where('d.occurred_at', '<', $this->time($to))
            ->where('d.baseline_proven', 1)
            ->where('d.recorded_at', '<', $this->time($asOf))->where('d.occurred_at', '<', $this->time($asOf))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('vendor_merchant_events as live')->whereColumn('live.id', 'd.id'))
            ->select(['d.id', 'd.tenant_scope_id as tenant_id', 'd.vendor_scope_id as vendor_id']);

        return DB::query()->fromSub($live->unionAll($deleted), 'population')->orderBy('id')->limit($limit + 1)->get()->all();
    }

    public function summaries(int $tenantId, array $vendorIds, CarbonImmutable $asOf): array
    {
        $result = [];
        foreach ($vendorIds as $vendorId) {
            $first = $this->known($tenantId, $vendorId, $asOf)->where('e.kind', Kind::APPROVED->value)->orderBy('e.id')->first();
            if ($first === null) {
                $deleted = DB::table('deleted_vendor_merchant_inceptions')->where('tenant_scope_id', $tenantId)->where('vendor_scope_id', $vendorId)
                    ->where('recorded_at', '<', $this->time($asOf))->where('occurred_at', '<', $this->time($asOf))->first();
                if ($deleted !== null) {
                    $result[(int) $vendorId] = ['id' => (int) $deleted->id, 'tenant_id' => $tenantId, 'vendor_id' => (int) $vendorId,
                        'association_id' => (int) $deleted->association_id, 'occurred_at' => $this->iso($deleted->occurred_at),
                        'recorded_at' => $this->iso($deleted->recorded_at), 'joined_at' => null, 'state_as_of' => 'unknown',
                        'state_proven' => false, 'baseline_proven' => (bool) $deleted->baseline_proven, 'is_test' => (bool) $deleted->is_test,
                        'provenance_known' => (bool) $deleted->provenance_known, 'scope_unavailable' => true,
                        'coverage' => ['complete' => false, 'reason' => 'source_scope_unavailable']];
                }

                continue;
            }
            $join = $this->known($tenantId, $vendorId, $asOf)->where('e.kind', Kind::JOINED->value)->orderBy('e.id')->first();
            $latest = $this->known($tenantId, $vendorId, $asOf)->whereNotIn('e.kind', [Kind::JOINED->value, Kind::BASELINE_PROVEN->value])->orderByDesc('e.id')->first();
            $legacy = DB::table('vendor_merchant_legacy_scopes')->where('tenant_id', $tenantId)->where('vendor_id', $vendorId)
                ->where('recorded_at', '<', $this->time($asOf))->exists();
            $attested = $join !== null && $this->known($tenantId, $vendorId, $asOf)->where('e.kind', Kind::BASELINE_PROVEN->value)
                ->where('e.association_id', $join->association_id)->where('e.id', '<', $first->id)->exists();
            $baseline = $join !== null && ! $legacy && ($join->baseline_proven || $attested) && $join->id < $first->id
                && CarbonImmutable::parse($join->occurred_at, 'UTC')->lte(CarbonImmutable::parse($first->occurred_at, 'UTC'))
                && CarbonImmutable::parse($first->occurred_at, 'UTC')->lte(CarbonImmutable::parse($first->recorded_at, 'UTC'));
            $result[(int) $vendorId] = ['id' => (int) $first->id, 'tenant_id' => $tenantId, 'vendor_id' => (int) $vendorId,
                'association_id' => (int) $first->association_id, 'occurred_at' => $this->iso($first->occurred_at),
                'recorded_at' => $this->iso($first->recorded_at), 'joined_at' => $this->iso($join?->occurred_at),
                'state_as_of' => $latest === null ? 'unknown' : strtolower(Kind::from((int) $latest->kind)->name),
                'state_proven' => $latest !== null, 'baseline_proven' => $baseline, 'is_test' => (bool) $first->is_test,
                'provenance_known' => true, 'coverage' => ['complete' => $baseline, 'reason' => $baseline ? null : 'unknown_workspace_baseline']];
        }

        return $result;
    }

    public function coverage(?int $tenantId, ?int $vendorId, CarbonImmutable $asOf, ?CarbonImmutable $from = null): array
    {
        $rollout = DB::table('vendor_merchant_source_state')->where('id', 1)->value('recorded_at');
        $legacy = DB::table('vendor_merchant_legacy_scopes')->when($tenantId !== null, fn ($q) => $q->where('tenant_id', $tenantId))
            ->when($vendorId !== null, fn ($q) => $q->where('vendor_id', $vendorId))->where('recorded_at', '<', $this->time($asOf))->count();
        $unknownJoins = $this->known($tenantId, $vendorId, $asOf)->where('e.kind', Kind::JOINED->value)->where('e.baseline_proven', 0)->where('e.is_test', 0)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('vendor_merchant_legacy_scopes as legacy')
                ->whereColumn('legacy.tenant_id', 'e.tenant_id')->whereColumn('legacy.vendor_id', 'e.vendor_id'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('vendor_merchant_events as proof')
                ->whereColumn('proof.tenant_id', 'e.tenant_id')->whereColumn('proof.vendor_id', 'e.vendor_id')
                ->whereColumn('proof.association_id', 'e.association_id')->where('proof.kind', Kind::BASELINE_PROVEN->value)
                ->where('proof.recorded_at', '<', $this->time($asOf))->where('proof.occurred_at', '<', $this->time($asOf)))
            ->select(['e.tenant_id', 'e.vendor_id'])->distinct();
        $unproven = DB::query()->fromSub($unknownJoins, 'unproven')->count();
        $unproven += DB::table('deleted_vendor_merchant_inceptions as d')->where('d.baseline_proven', 0)->where('d.is_test', 0)
            ->when($tenantId !== null, fn ($q) => $q->where('d.tenant_scope_id', $tenantId))->when($vendorId !== null, fn ($q) => $q->where('d.vendor_scope_id', $vendorId))
            ->where('d.recorded_at', '<', $this->time($asOf))->where('d.occurred_at', '<', $this->time($asOf))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('vendor_merchant_legacy_scopes as legacy')
                ->whereColumn('legacy.tenant_id', 'd.tenant_scope_id')->whereColumn('legacy.vendor_id', 'd.vendor_scope_id'))->count();
        $started = $rollout !== null && CarbonImmutable::parse($rollout, 'UTC')->lt($asOf);
        $beforeRollout = $from !== null && ($rollout === null || $from->lt(CarbonImmutable::parse($rollout, 'UTC')));
        $unavailable = DB::table('deleted_vendor_merchant_inceptions')->when($tenantId !== null, fn ($q) => $q->where('tenant_scope_id', $tenantId))
            ->when($vendorId !== null, fn ($q) => $q->where('vendor_scope_id', $vendorId))
            ->where('recorded_at', '<', $this->time($asOf))->where('occurred_at', '<', $this->time($asOf))->count();

        return ['complete' => $started && ! $beforeRollout && $legacy === 0 && $unproven === 0 && $unavailable === 0, 'source_rollout_at' => $this->iso($rollout),
            'legacy_scope_unresolved' => $legacy > 0 || $unproven > 0 || ! $started || $beforeRollout, 'unknown_baseline' => $legacy + $unproven, 'unknown_time' => 0,
            'unknown_provenance' => 0, 'scope_unavailable' => $unavailable,
            'reason' => $unavailable > 0 ? 'source_scope_unavailable' : ($started && ! $beforeRollout && $legacy === 0 && $unproven === 0 ? null : 'legacy_or_missing_source')];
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
