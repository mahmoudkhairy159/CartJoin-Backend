<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Repositories;

use Illuminate\Support\Collection;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\PriceList\App\Contracts\PriceListItemRepositoryInterface;
use Modules\PriceList\App\Models\PriceList;
use Modules\PriceList\App\Models\PriceListItem;

class PriceListItemRepository extends CustomBaseRepository implements PriceListItemRepositoryInterface
{
    public function model(): string
    {
        return PriceListItem::class;
    }

    protected function fileFields(): array
    {
        return [];
    }

    public function hasItems(PriceList $list): bool
    {
        return $list->items()->exists();
    }

    public function thresholds(PriceList $list, array $variantIds): Collection
    {
        return $list->items()->whereIn('variant_id', $variantIds)->pluck('min_quantity', 'variant_id');
    }

    public function remove(PriceList $list, int $itemId): void
    {
        if (! $list->items()->findOrFail($itemId)->delete()) {
            throw new \RuntimeException(__('basemodule::app.delete-failed'));
        }
    }
}
