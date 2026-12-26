<?php

declare(strict_types=1);

namespace Modules\Review\App\Filters;

final class VendorProductQuestionFilter extends ProductQuestionFilter
{
    public function search($search): static
    {
        if (! is_string($search) || trim($search) === '') {
            return $this;
        }

        $pattern = '%'.trim($search).'%';

        return $this->where(fn ($query) => $query->whereLike('question', $pattern)
            ->orWhereHas('product', fn ($product) => $product->whereLike('sku', $pattern)
                ->orWhereLike('slug', $pattern)
                ->orWhereTranslationLike('name', $pattern)));
    }
}
