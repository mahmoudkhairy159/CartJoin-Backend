<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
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

    public function source(string $table, int $tenantId): QueryBuilder
    {
        return DB::table($table)->where('tenant_id', $tenantId);
    }
}
