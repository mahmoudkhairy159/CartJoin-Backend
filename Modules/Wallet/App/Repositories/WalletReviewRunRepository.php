<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\App\Contracts\WalletReviewRunRepositoryInterface;
use Modules\Wallet\App\Enums\WalletReviewRunStatus as RunStatus;
use Modules\Wallet\App\Models\WalletReconciliationRun;
use Modules\Wallet\App\Repositories\Concerns\TenantScopedRepository;

final class WalletReviewRunRepository extends TenantScopedRepository implements WalletReviewRunRepositoryInterface
{
    public function model(): string
    {
        return WalletReconciliationRun::class;
    }

    private function runs(?int $tenant): Builder
    {
        // Only the platform read surface passes a null scope.
        return $tenant === null ? DB::table('wallet_reconciliation_runs') : $this->queryForTenant($tenant)->toBase();
    }

    private function findings(object $run): Builder
    {
        return DB::table('wallet_reconciliation_run_findings as f')->join('wallet_reconciliation_cases as c', 'c.id', '=', 'f.case_id')
            ->where('f.tenant_id', $run->tenant_id)->where('c.tenant_id', $run->tenant_id)->where('f.run_id', $run->id)
            ->select(['c.public_id', 'c.case_type', 'f.evidence_hash', 'f.detected_at'])->orderBy('f.id');
    }

    public function page(?int $tenant, int $number): LengthAwarePaginator
    {
        return $this->runs($tenant)->latest('id')->paginate(25, ['*'], 'page', $number);
    }

    public function byPublicId(?int $tenant, string $publicId): ?object
    {
        return $this->runs($tenant)->where('public_id', $publicId)->first();
    }

    public function forUpdate(int $tenant, string $publicId): ?object
    {
        return $this->runs($tenant)->where('public_id', $publicId)->lockForUpdate()->first();
    }

    public function attachFindings(object $run, int $page): void
    {
        $findings = $this->findings($run);
        $run->finding_count = (clone $findings)->count();
        $run->findings = $findings->forPage(max(1, $page), 50)->get();
    }

    public function lockTenant(int $tenant): void
    {
        DB::table('tenants')->where('id', $tenant)->lockForUpdate()->firstOrFail();
    }

    public function byRequestKey(int $tenant, string $key): ?object
    {
        return $this->runs($tenant)->where('request_key', $key)->first();
    }

    public function lastOrderId(int $tenant): int
    {
        return (int) DB::table('orders')->where('tenant_id', $tenant)->max('id');
    }

    public function startRun(int $tenant, string $id, string $key, array $limits): void
    {
        $this->runs($tenant)->insert([
            'public_id' => $id, 'tenant_id' => $tenant, 'request_key' => $key,
            'source_limits' => json_encode($limits, JSON_THROW_ON_ERROR),
            'last_order_id' => $this->lastOrderId($tenant),
            'last_account_id' => DB::table('wallet_accounts')->where('tenant_id', $tenant)->max('id') ?? 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function updateRun(int $tenant, int $runId, array $changes): void
    {
        $this->runs($tenant)->where('id', $runId)->update($changes);
    }

    public function nextAccount(int $tenant, int $cursor, int $last): ?int
    {
        $account = DB::table('wallet_accounts')->where('tenant_id', $tenant)->where('id', '>', $cursor)
            ->where('id', '<=', $last)->orderBy('id')->lockForUpdate()->value('id');

        return $account === null ? null : (int) $account;
    }

    public function recordFindings(int $tenant, int $run, array $keys): void
    {
        foreach (array_chunk($keys, 100) as $chunk) {
            $cases = DB::table('wallet_reconciliation_cases')->where('tenant_id', $tenant)->whereIn('deduplication_key', $chunk)
                ->get(['id', 'evidence_hash']);
            $records = $cases->map(fn ($case) => ['tenant_id' => $tenant, 'run_id' => $run, 'case_id' => $case->id,
                'evidence_hash' => $case->evidence_hash, 'detected_at' => now()])->all();
            if ($records !== []) {
                DB::table('wallet_reconciliation_run_findings')->insert($records);
            }
        }
    }

    public function staleRuns(int $tenantId): iterable
    {
        return $this->runs($tenantId)->whereIn('status', [RunStatus::QUEUED->value, RunStatus::RUNNING->value])
            ->where('updated_at', '<', now()->subMinutes(10))->lazyById(100);
    }

    public function markFailed(int $tenantId, string $runId): void
    {
        $this->runs($tenantId)->where('public_id', $runId)
            ->whereIn('status', [RunStatus::QUEUED->value, RunStatus::RUNNING->value])
            ->update(['status' => RunStatus::FAILED->value, 'updated_at' => now()]);
    }
}
