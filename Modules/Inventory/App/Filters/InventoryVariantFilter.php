<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Filters;

use EloquentFilter\ModelFilter;
use Illuminate\Database\Eloquent\Builder;

class InventoryVariantFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function (Builder $query) use ($search): void {
            $query->whereLike('sku', "%$search%")
                ->orWhereHas('translations', fn (Builder $translation) => $translation->whereLike('name', "%$search%"))
                ->orWhereHas('product.translations', fn (Builder $translation) => $translation->whereLike('name', "%$search%"))
                ->orWhereHas('attributeValues.translations', fn (Builder $translation) => $translation->whereLike('label', "%$search%"));
        });
    }
}
