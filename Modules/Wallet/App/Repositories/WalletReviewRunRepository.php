<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Repositories;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\App\Models\WalletReconciliationRun;
use Modules\Wallet\App\Repositories\Concerns\TenantScopedRepository;

final class WalletReviewRunRepository extends TenantScopedRepository
{
    public function model(): string
    {
        return WalletReconciliationRun::class;
    }

    public function runs(?int $tenant): Builder
    {
        // Only the platform read surface passes a null scope.
        return $tenant === null ? DB::table('wallet_reconciliation_runs') : $this->queryForTenant($tenant)->toBase();
    }

    public function findings(object $run): Builder
    {
        return DB::table('wallet_reconciliation_run_findings as f')->join('wallet_reconciliation_cases as c', 'c.id', '=', 'f.case_id')
            ->where('f.tenant_id', $run->tenant_id)->where('c.tenant_id', $run->tenant_id)->where('f.run_id', $run->id)
            ->select(['c.public_id', 'c.case_type', 'f.evidence_hash', 'f.detected_at'])->orderBy('f.id');
    }
}
