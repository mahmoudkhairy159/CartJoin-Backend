<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Modules\GiftCard\App\Enums\GiftCardWorkStatus;
use Modules\GiftCard\App\Models\GiftCardCase;
use Modules\GiftCard\App\Models\GiftCardExport;
use Modules\GiftCard\App\Models\GiftCardReconciliationRun;
use Modules\GiftCard\App\Repositories\Concerns\TenantScopedRepository;

final class GiftCardOperationsRepository extends TenantScopedRepository
{
    public function model(): string
    {
        return GiftCardCase::class;
    }

    public function cases(?int $tenantId): Builder
    {
        return $tenantId === null ? $this->model->newQuery() : $this->queryForTenant($tenantId);
    }

    public function runs(?int $tenantId): Builder
    {
        return GiftCardReconciliationRun::query()->when($tenantId !== null, fn (Builder $query) => $query->where('tenant_id', $tenantId));
    }

    public function exports(int $tenantId): Builder
    {
        return GiftCardExport::query()->where('tenant_id', $tenantId);
    }

    public function latestFindings(?int $tenantId): iterable
    {
        $lastRuns = $this->runs($tenantId)->where('status', GiftCardWorkStatus::SUCCEEDED->value)
            ->selectRaw('MAX(id)')->groupBy('tenant_id');

        return DB::table('gift_card_reconciliation_findings')->whereIn('run_id', $lastRuns)
            ->when($tenantId !== null, fn (QueryBuilder $query) => $query->where('tenant_id', $tenantId))
            ->select('tenant_id', 'snapshot')->cursor();
    }

    public function source(string $table, int $tenantId): QueryBuilder
    {
        return DB::table($table)->where('tenant_id', $tenantId);
    }
}
