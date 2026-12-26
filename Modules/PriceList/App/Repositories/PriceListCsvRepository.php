<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\PriceList\App\Contracts\PriceListCsvRepositoryInterface;
use Modules\PriceList\App\Enums\PriceListCsvKind;
use Modules\PriceList\App\Models\PriceListCsvRun;

final class PriceListCsvRepository extends CustomBaseRepository implements PriceListCsvRepositoryInterface
{
    public function model(): string
    {
        return PriceListCsvRun::class;
    }

    public function createRun(array $data): PriceListCsvRun
    {
        $run = new PriceListCsvRun($data);
        $this->persist($run);

        return $run;
    }

    private function forWorker(int $tenantId, string $runId): Builder
    {
        return PriceListCsvRun::query()->where('tenant_id', $tenantId)->whereKey($runId);
    }

    public function forActor(int $tenantId, int $actorId, int $listId, string $runId, PriceListCsvKind $kind, bool $lock): PriceListCsvRun
    {
        return $this->forWorker($tenantId, $runId)
            ->where('tenant_admin_id', $actorId)
            ->where('price_list_id', $listId)
            ->where('kind', $kind->value)
            ->where('expires_at', '>', now())
            ->when($lock, fn ($query) => $query->lockForUpdate())->firstOrFail();
    }

    /** @return Collection<int, object> */
    public function variantsForSkus(int $tenantId, array $skus): Collection
    {
        return DB::table('product_variants as variants')
            ->join('products', 'products.id', '=', 'variants.product_id')
            ->where('variants.tenant_id', $tenantId)
            ->where('products.tenant_id', $tenantId)
            ->whereIn('variants.sku', $skus)
            ->get(['variants.id', 'variants.sku', 'products.vendor_id']);
    }

    /** @return Collection<int, object> */
    public function exportRows(int $tenantId, int $listId, int $draftId, int $limit): Collection
    {
        return DB::table('price_list_version_items as items')
            ->join('price_list_versions as versions', 'versions.id', '=', 'items.price_list_version_id')
            ->leftJoin('product_variants as variants', function (JoinClause $join) use ($tenantId): void {
                $join->on('variants.id', '=', 'items.variant_id')->where('variants.tenant_id', $tenantId);
            })
            ->where('versions.tenant_id', $tenantId)
            ->where('versions.price_list_id', $listId)
            ->where('items.price_list_version_id', $draftId)
            ->orderBy('variants.sku')
            ->orderBy('items.variant_id')
            ->orderBy('items.min_quantity')
            ->limit($limit)
            ->get(['variants.sku', 'items.min_quantity', 'items.price']);
    }

    public function lockRun(int $tenantId, string $runId, bool $requireCurrent = false): ?PriceListCsvRun
    {
        return $this->forWorker($tenantId, $runId)
            ->when($requireCurrent, fn ($query) => $query->where('expires_at', '>', now()))
            ->lockForUpdate()->first();
    }

    public function persist(PriceListCsvRun $run, array $changes = []): void
    {
        if (! $run->forceFill($changes)->save()) {
            throw new \RuntimeException(__('basemodule::app.update-failed'));
        }
    }
}
