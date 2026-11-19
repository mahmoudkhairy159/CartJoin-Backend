<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Repositories;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Tenant\App\Contracts\MerchantLifecycleRepositoryInterface;
use Modules\Tenant\App\Enums\CommerceMode;
use Modules\Tenant\App\Enums\MerchantLifecycleEventKind as Kind;
use Modules\Tenant\App\Models\MerchantLifecycleEvent;
use Modules\Tenant\App\Models\Tenant;
use Modules\Tenant\App\Models\TenantSetting;
use Modules\Tenant\App\Support\MerchantDeletionEvidenceBuffer;

final class MerchantLifecycleRepository extends CustomBaseRepository implements MerchantLifecycleRepositoryInterface
{
    public function model(): string
    {
        return MerchantLifecycleEvent::class;
    }

    public function created(Tenant $tenant): void
    {
        $this->append((int) $tenant->id, Kind::CREATED, 'created:'.$tenant->id, ['active' => (int) (bool) $tenant->is_active]);
    }

    public function activeChanged(Tenant $tenant): void
    {
        $this->append((int) $tenant->id, Kind::ACTIVE_CHANGED, (string) Str::uuid(), ['active' => (int) (bool) $tenant->is_active]);
    }

    public function deleting(Tenant $tenant): void
    {
        app(MerchantDeletionEvidenceBuffer::class)->remember($tenant, null);
        if (! Schema::hasTable('tenant_merchant_events') || ! Schema::hasTable('deleted_tenant_merchant_inceptions')) {
            return;
        }
        $now = CarbonImmutable::now('UTC');
        $original = DB::table('tenant_merchant_events')->where('tenant_id', $tenant->id)->where('kind', Kind::CREATED->value)
            ->where('recorded_at', '<=', $now->format('Y-m-d H:i:s.u'))->where('occurred_at', '<=', $now->format('Y-m-d H:i:s.u'))->first();
        if ($original !== null) {
            app(MerchantDeletionEvidenceBuffer::class)->remember($tenant, ['id' => $original->id, 'tenant_scope_id' => $tenant->id,
                'is_test' => $original->is_test, 'provenance_known' => 1, 'baseline_proven' => 1,
                'occurred_at' => $original->occurred_at, 'recorded_at' => $original->recorded_at,
                'deletion_observed_at' => $now->format('Y-m-d H:i:s.u')]);
        }
    }

    public function deleted(Tenant $tenant): void
    {
        $record = app(MerchantDeletionEvidenceBuffer::class)->take($tenant);
        if ($record !== null) {
            $record['deletion_observed_at'] = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.u');
            DB::table('deleted_tenant_merchant_inceptions')->insertOrIgnore($record);
        }
    }

    public function modeChanged(TenantSetting $setting): void
    {
        $this->append((int) $setting->tenant_id, Kind::MODE_CHANGED, (string) Str::uuid(),
            ['mode' => $setting->vendor_marketplace_enabled ? CommerceMode::MARKETPLACE->value : CommerceMode::STORE->value]);
    }

    public function ownerAccess(int $tenantId, int $tenantAdminId): void
    {
        if (! DB::table('tenant_admins')->where('tenant_id', $tenantId)->where('id', $tenantAdminId)
            ->where('is_owner', 1)->where('is_active', 1)->where('blocked', 0)->whereNull('deleted_by_user_at')->exists()) {
            return;
        }
        $this->append($tenantId, Kind::OWNER_ACCESS, 'owner-first:'.$tenantId.':'.(int) config('tenant.merchant_lifecycle_source_is_test', false), ['actor_id' => $tenantAdminId]);
    }

    public function provisioned(int $tenantId, int $applicationId, int $mode): void
    {
        if (! Schema::hasTable('tenant_merchant_events') || ! Schema::hasTable('deleted_tenant_merchant_inceptions')) {
            return;
        }
        abort_unless(CommerceMode::tryFrom($mode) !== null && $applicationId > 0, 422);
        // No creation receipt means a legacy tenant, not a newly reconstructed inception.
        if (! DB::table('tenant_merchant_events')->where('tenant_id', $tenantId)->where('kind', Kind::CREATED->value)->exists()) {
            return;
        }
        $existing = DB::table('tenant_merchant_events')->where('tenant_id', $tenantId)->where('kind', Kind::PROVISIONED->value)->first();
        abort_if($existing !== null && ((int) $existing->application_id !== $applicationId || (int) $existing->mode !== $mode), 409);
        $this->append($tenantId, Kind::PROVISIONED, 'provisioned:'.$tenantId, ['application_id' => $applicationId, 'mode' => $mode]);
    }

    private function append(int $tenantId, Kind $kind, string $key, array $data): void
    {
        if (! Schema::hasTable('tenant_merchant_events') || ! Schema::hasTable('deleted_tenant_merchant_inceptions')) {
            return;
        }
        $now = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.u');
        DB::table('tenant_merchant_events')->insertOrIgnore(['tenant_id' => $tenantId, 'kind' => $kind->value,
            'source_key' => hash('sha256', $key), 'occurred_at' => $now, 'recorded_at' => $now,
            'is_test' => (int) config('tenant.merchant_lifecycle_source_is_test', false), ...$data]);
    }

    public function batch(?int $tenantId, CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $asOf, int $afterId, int $limit): array
    {
        $live = DB::table('tenant_merchant_events')->where('kind', Kind::CREATED->value)
            ->when($tenantId !== null, fn ($q) => $q->where('tenant_id', $tenantId))
            ->where('id', '>', $afterId)->where('occurred_at', '>=', $this->time($from))->where('occurred_at', '<', $this->time($to))
            ->where('occurred_at', '<', $this->time($asOf))->where('recorded_at', '<', $this->time($asOf))
            ->select(['id', 'tenant_id']);
        $deleted = DB::table('deleted_tenant_merchant_inceptions')->when($tenantId !== null, fn ($q) => $q->where('tenant_scope_id', $tenantId))
            ->where('id', '>', $afterId)->where('occurred_at', '>=', $this->time($from))->where('occurred_at', '<', $this->time($to))
            ->where('occurred_at', '<', $this->time($asOf))->where('recorded_at', '<', $this->time($asOf))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('tenant_merchant_events as live')->where('live.kind', Kind::CREATED->value)->whereColumn('live.id', 'deleted_tenant_merchant_inceptions.id'))
            ->select(['id', 'tenant_scope_id as tenant_id']);

        return DB::query()->fromSub($live->unionAll($deleted), 'population')->orderBy('id')->limit($limit + 1)->get()->all();
    }

    public function summaries(array $tenantIds, CarbonImmutable $asOf): array
    {
        $result = [];
        foreach ($tenantIds as $tenantId) {
            $query = fn () => DB::table('tenant_merchant_events')->where('tenant_id', $tenantId)
                ->where('recorded_at', '<', $this->time($asOf))->where('occurred_at', '<', $this->time($asOf));
            $created = $query()->where('kind', Kind::CREATED->value)->orderBy('id')->first();
            if ($created === null) {
                $deleted = DB::table('deleted_tenant_merchant_inceptions')->where('tenant_scope_id', $tenantId)
                    ->where('recorded_at', '<', $this->time($asOf))->where('occurred_at', '<', $this->time($asOf))->first();
                if ($deleted !== null) {
                    $result[(int) $tenantId] = ['id' => (int) $deleted->id, 'tenant_id' => (int) $tenantId,
                        'occurred_at' => $this->iso($deleted->occurred_at), 'recorded_at' => $this->iso($deleted->recorded_at),
                        'inception_kind' => null, 'application_id' => null, 'mode_at_inception' => null,
                        'owner_access' => $this->fact(null), 'state_as_of' => ['active' => null, 'mode' => null, 'complete' => false],
                        'is_test' => (bool) $deleted->is_test, 'provenance_known' => (bool) $deleted->provenance_known,
                        'baseline_proven' => (bool) $deleted->baseline_proven, 'scope_unavailable' => true,
                        'coverage' => ['complete' => false, 'reason' => 'source_scope_unavailable']];
                }

                continue;
            }
            $provisioned = $query()->where('kind', Kind::PROVISIONED->value)->orderBy('id')->first();
            $owner = $query()->where('kind', Kind::OWNER_ACCESS->value)->where('is_test', (int) $created->is_test)
                ->where('occurred_at', '>=', $created->occurred_at)->orderBy('id')->first();
            $invalidOwner = $query()->where('kind', Kind::OWNER_ACCESS->value)->where('is_test', (int) $created->is_test)
                ->where('occurred_at', '<', $created->occurred_at)->exists();
            $active = $query()->whereNotNull('active')->orderByDesc('id')->value('active');
            $mode = $query()->whereNotNull('mode')->orderByDesc('id')->value('mode');
            $result[(int) $tenantId] = ['id' => (int) $created->id, 'tenant_id' => (int) $tenantId,
                'occurred_at' => $this->iso($created->occurred_at), 'recorded_at' => $this->iso($created->recorded_at),
                'inception_kind' => $provisioned === null ? 'direct_creation' : 'application_provisioned',
                'application_id' => $provisioned === null ? null : (int) $provisioned->application_id,
                'mode_at_inception' => $provisioned === null ? null : strtolower(CommerceMode::from((int) $provisioned->mode)->name),
                'owner_access' => $this->fact($owner),
                'state_as_of' => ['active' => $active === null ? null : (bool) $active,
                    'mode' => $mode === null ? null : strtolower(CommerceMode::from((int) $mode)->name), 'complete' => $active !== null && $mode !== null],
                'is_test' => (bool) $created->is_test, 'provenance_known' => true, 'baseline_proven' => true,
                'coverage' => ['complete' => ! $invalidOwner, 'reason' => $invalidOwner ? 'owner_access_before_inception' : null]];
        }

        return $result;
    }

    public function coverage(?int $tenantId, CarbonImmutable $asOf, ?CarbonImmutable $from = null): array
    {
        $rollout = DB::table('tenant_merchant_source_state')->where('id', 1)->value('recorded_at');
        $legacy = DB::table('tenant_merchant_legacy_scopes')->when($tenantId !== null, fn ($q) => $q->where('tenant_id', $tenantId))
            ->where('recorded_at', '<', $this->time($asOf))->count();
        $started = $rollout !== null && CarbonImmutable::parse($rollout, 'UTC')->lt($asOf);
        $beforeRollout = $from !== null && ($rollout === null || $from->lt(CarbonImmutable::parse($rollout, 'UTC')));
        $unavailable = DB::table('deleted_tenant_merchant_inceptions')->when($tenantId !== null, fn ($q) => $q->where('tenant_scope_id', $tenantId))
            ->where('recorded_at', '<', $this->time($asOf))->where('occurred_at', '<', $this->time($asOf))->count();

        return ['complete' => $started && ! $beforeRollout && $legacy === 0 && $unavailable === 0, 'source_rollout_at' => $this->iso($rollout),
            'legacy_scope_unresolved' => $legacy > 0 || ! $started || $beforeRollout, 'unknown_baseline' => $legacy,
            'unknown_time' => 0, 'unknown_provenance' => 0, 'scope_unavailable' => $unavailable,
            'reason' => $unavailable > 0 ? 'source_scope_unavailable' : ($started && ! $beforeRollout && $legacy === 0 ? null : 'legacy_or_missing_source')];
    }

    private function fact(?object $row): array
    {
        return ['observed' => $row !== null, 'occurred_at' => $this->iso($row?->occurred_at),
            'recorded_at' => $this->iso($row?->recorded_at), 'first_proven' => $row !== null];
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
