<?php

declare(strict_types=1);

namespace Modules\Review\App\Filters;

use App\Support\ListDateRange;
use EloquentFilter\ModelFilter;

class ProductQuestionFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('question', "%$search%")
                ->orWhereHas('product', function ($q) use ($search) {
                    $q->whereLike('sku', "%$search%")
                        ->orWhereLike('slug', "%$search%")
                        ->orWhereTranslationLike('name', "%$search%");
                })
                ->orWhereHas('user', function ($q) use ($search) {
                    $q->whereLike('name', "%$search%")
                        ->orWhereLike('email', "%$search%")
                        ->orWhereLike('phone', "%$search%");
                })
                ->orWhereHas('tenant', function ($q) use ($search) {
                    $q->whereTranslationLike('name', "%$search%")
                        ->orWhereLike('code', "%$search%");
                });
        });
    }

    public function status($status)
    {
        return $this->where('status', $status);
    }

    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function productId($id)
    {
        return $this->where('product_id', $id);
    }

    public function userId($id)
    {
        return $this->where('user_id', $id);
    }

    /**
     * Split the queue into "answered" and "awaiting answer".
     *
     * Unlike a review reply, an answer is not restricted by responder type —
     * a question answered by the tenant "as the store" is answered as far as
     * the vendor's outstanding work goes, and `is_official` already records
     * who said it.
     *
     * Optional and additive — omit `hasAnswer` and nothing is constrained.
     */
    public function hasAnswer($value)
    {
        return $this->when(
            filter_var($value, FILTER_VALIDATE_BOOLEAN),
            fn ($q) => $q->whereHas('answers'),
            fn ($q) => $q->whereDoesntHave('answers'),
        );
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            ListDateRange::apply($this, $dates);
        }

        return $this;
    }
}
