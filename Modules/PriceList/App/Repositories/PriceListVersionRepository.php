<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Repositories;

use App\Support\ApiPagination;
use DateTimeInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\PriceList\App\Contracts\PriceListVersionRepositoryInterface;
use Modules\PriceList\App\Models\PriceList;
use Modules\PriceList\App\Models\PriceListVersion;

class PriceListVersionRepository extends CustomBaseRepository implements PriceListVersionRepositoryInterface
{
    private const VERSION_RELATIONS = ['currency:id,code', 'userGroup:id,tenant_id,name,archived_at'];

    public function model(): string
    {
        return PriceListVersion::class;
    }

    public function effectiveAt(PriceList $list, DateTimeInterface $evaluatedAt): ?PriceListVersion
    {
        return $this->forList($list)
            ->whereNotNull('published_at')->whereNull('cancelled_at')->where('activates_at', '<=', PriceListVersion::utcTimestamp($evaluatedAt))
            ->orderByDesc('activates_at')->orderByDesc('id')->first();
    }

    public function copyItems(PriceListVersion $target, PriceList|PriceListVersion $source, bool $copyAgreement = false): void
    {
        $columns = ['price_list_version_id', 'variant_id', 'min_quantity', 'price', 'created_at', 'updated_at'];
        $rows = $source->items()->getQuery()->toBase()
            ->selectRaw('?, variant_id, COALESCE(min_quantity, 1), price, ?, ?', [$target->id, now(), now()]);
        if ($copyAgreement) {
            $columns[] = 'vendor_agreement';
            $rows->addSelect('vendor_agreement');
        }
        DB::table('price_list_version_items')->insertUsing(
            $columns, $rows,
        );
    }

    public function upsertItems(PriceListVersion $version, array $items): void
    {
        $now = now();
        foreach (array_chunk($items, 150) as $chunk) {
            DB::table('price_list_version_items')->upsert(array_map(static fn (array $item): array => [
                'price_list_version_id' => $version->id,
                'variant_id' => $item['variant_id'],
                'min_quantity' => $item['min_quantity'],
                'price' => $item['price'],
                'created_at' => $now,
                'updated_at' => $now,
            ], $chunk), ['price_list_version_id', 'variant_id', 'min_quantity'], ['price', 'updated_at']);
        }
    }

    public function tierChanges(?PriceListVersion $previous, PriceListVersion $current): array
    {
        if ($previous === null) {
            return ['added_tiers' => $current->items()->count(), 'removed_tiers' => 0, 'changed_tiers' => 0];
        }

        $currentRows = $this->tierComparison((int) $current->id, (int) $previous->id);

        return [
            'added_tiers' => (clone $currentRows)->whereNull('compared_tiers.id')->count(),
            'removed_tiers' => $this->tierComparison((int) $previous->id, (int) $current->id)->whereNull('compared_tiers.id')->count(),
            'changed_tiers' => $currentRows->whereNotNull('compared_tiers.id')->where(fn ($query) => $query
                ->whereColumn('tiers.price', '<>', 'compared_tiers.price')
                ->orWhere(fn ($query) => $query->whereNull('tiers.price')->whereNotNull('compared_tiers.price'))
                ->orWhere(fn ($query) => $query->whereNotNull('tiers.price')->whereNull('compared_tiers.price')))->count(),
        ];
    }

    private function tierComparison(int $version, int $comparedVersion): Builder
    {
        return DB::table('price_list_version_items as tiers')
            ->leftJoin('price_list_version_items as compared_tiers', fn ($join) => $join
                ->on('compared_tiers.variant_id', '=', 'tiers.variant_id')
                ->on('compared_tiers.min_quantity', '=', 'tiers.min_quantity')
                ->where('compared_tiers.price_list_version_id', $comparedVersion))
            ->where('tiers.price_list_version_id', $version);
    }

    private function forList(PriceList $list): HasMany
    {
        return $list->versions()->where('tenant_id', $list->tenant_id);
    }

    public function withHeader(PriceListVersion $version): PriceListVersion
    {
        return $version->load(self::VERSION_RELATIONS);
    }

    public function history(PriceList $list, int $perPage): array
    {
        $versions = $this->forList($list)->with(self::VERSION_RELATIONS)->withCount('items');

        return [
            'draft' => (clone $versions)->whereNull('published_at')->first(),
            'versions' => $versions->whereNotNull('published_at')
                ->orderByDesc('activates_at')->orderByDesc('id')->paginate(ApiPagination::limit($perPage)),
        ];
    }

    public function options(PriceList $list, ?int $versionId, int $perPage): LengthAwarePaginator
    {
        return $this->forList($list)
            ->when($versionId !== null, fn ($query) => $query->whereKey($versionId))
            ->orderByRaw('published_at IS NOT NULL')
            ->orderByDesc('activates_at')
            ->orderByDesc('id')
            ->paginate(ApiPagination::limit($perPage), ['id']);
    }

    public function lastPublished(PriceList $list): ?PriceListVersion
    {
        return $this->forList($list)->whereNotNull('published_at')
            ->orderByDesc('activates_at')->orderByDesc('id')->first();
    }

    public function lockDraft(PriceList $list): ?PriceListVersion
    {
        return $this->forList($list)->whereNull('published_at')->lockForUpdate()->first();
    }

    public function tierCount(PriceListVersion $version): int
    {
        return $version->items()->count();
    }

    public function hasTiers(PriceListVersion $version, bool $percentageOnly = false): bool
    {
        return $version->items()->when($percentageOnly, fn ($query) => $query->whereNull('price'))->exists();
    }

    public function tiers(PriceListVersion $version, int $perPage): LengthAwarePaginator
    {
        return $version->items()->orderBy('variant_id')->orderBy('min_quantity')->paginate(min(100, max(1, $perPage)));
    }

    public function removeTier(PriceListVersion $version, int $itemId): void
    {
        if (! $version->items()->findOrFail($itemId)->delete()) {
            throw new \RuntimeException(__('basemodule::app.delete-failed'));
        }
    }

    public function rollbackSource(PriceList $list, int $sourceVersionId): PriceListVersion
    {
        return $this->forList($list)->whereNotNull('published_at')
            ->whereNull('cancelled_at')->where('activates_at', '<=', PriceListVersion::utcTimestamp(now()))->findOrFail($sourceVersionId);
    }

    public function lockPublished(PriceList $list, int $versionId): PriceListVersion
    {
        return $this->forList($list)->whereNotNull('published_at')->lockForUpdate()->findOrFail($versionId);
    }

    public function previewVersion(PriceList $list, int $versionId): PriceListVersion
    {
        return $this->forList($list)->findOrFail($versionId);
    }

    public function hasSchedule(PriceList $list, DateTimeInterface $evaluatedAt): bool
    {
        return $this->forList($list)->whereNotNull('published_at')
            ->whereNull('cancelled_at')->where('activates_at', '>', PriceListVersion::utcTimestamp($evaluatedAt))->exists();
    }

    public function hasDraft(PriceList $list): bool
    {
        return $this->forList($list)->whereNull('published_at')->exists();
    }

    public function thresholds(PriceListVersion $draft, array $variantIds): Collection
    {
        return $draft->items()->whereIntegerInRaw('variant_id', $variantIds)->get(['variant_id', 'min_quantity'])
            ->groupBy('variant_id');
    }

    public function conflicts(PriceList $list, DateTimeInterface $activation): bool
    {
        return $this->forList($list)->whereNull('cancelled_at')
            ->where('activates_at', PriceListVersion::utcTimestamp($activation))->exists();
    }

    public function activeCurrency(int $currencyId): bool
    {
        return DB::table('currencies')->where('id', $currencyId)->where('is_active', 1)->exists();
    }

    public function persist(PriceListVersion $version): void
    {
        if (! $version->save()) {
            throw new \RuntimeException(__('basemodule::app.update-failed'));
        }
    }

    public function createVersion(PriceList $list, array $fields): PriceListVersion
    {
        $version = new PriceListVersion;
        $version->forceFill([...$fields, 'tenant_id' => $list->tenant_id, 'price_list_id' => $list->id]);
        $this->persist($version);

        return $version;
    }

    public function minimumQuantity(PriceList|PriceListVersion $header, int $variantId, bool $requirePrice): ?int
    {
        $minimum = $header->items()->where('variant_id', $variantId)
            ->when($requirePrice, fn ($query) => $query->whereNotNull('price'))
            ->selectRaw('MIN(COALESCE(min_quantity, 1)) as threshold')->first()?->threshold;

        return $minimum === null ? null : (int) $minimum;
    }
}
