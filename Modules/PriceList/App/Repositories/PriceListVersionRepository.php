<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Repositories;

use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\PriceList\App\Models\PriceList;
use Modules\PriceList\App\Models\PriceListVersion;

class PriceListVersionRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return PriceListVersion::class;
    }

    public function effectiveAt(PriceList $list, DateTimeInterface $evaluatedAt): ?PriceListVersion
    {
        return $list->versions()->where('tenant_id', $list->tenant_id)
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

    private function tierComparison(int $version, int $comparedVersion): \Illuminate\Database\Query\Builder
    {
        return DB::table('price_list_version_items as tiers')
            ->leftJoin('price_list_version_items as compared_tiers', fn ($join) => $join
                ->on('compared_tiers.variant_id', '=', 'tiers.variant_id')
                ->on('compared_tiers.min_quantity', '=', 'tiers.min_quantity')
                ->where('compared_tiers.price_list_version_id', $comparedVersion))
            ->where('tiers.price_list_version_id', $version);
    }
}
