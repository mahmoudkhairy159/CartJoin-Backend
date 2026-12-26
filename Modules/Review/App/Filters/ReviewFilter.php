<?php

declare(strict_types=1);

namespace Modules\Review\App\Filters;

use App\Support\ListDateRange;
use EloquentFilter\ModelFilter;
use Modules\Review\App\Models\ReviewResponse;

class ReviewFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('title', "%$search%")
                ->orWhereLike('body', "%$search%")
                ->orWhereHas('user', function ($q) use ($search) {
                    $q->whereLike('name', "%$search%")
                        ->orWhereLike('email', "%$search%");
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

    public function rating($rating)
    {
        return $this->where('rating', $rating);
    }

    public function maximumRating(mixed $rating): static
    {
        $maximum = filter_var($rating, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5]]);

        return $maximum === false ? $this : $this->where('rating', '<=', $maximum);
    }

    public function hasPhotos(mixed $value): static
    {
        return match (filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)) {
            true => $this->whereHas('images'),
            false => $this->whereDoesntHave('images'),
            null => $this,
        };
    }

    public function isVerifiedPurchase($value)
    {
        return $this->where('is_verified_purchase', (bool) $value);
    }

    /**
     * Split the queue into "replied" and "awaiting reply" — the vendor's whole
     * job on this screen, which until now could only be decided by counting
     * `responses` client-side after the fact.
     *
     * A VENDOR reply specifically: a review may also carry a tenant
     * store-reply, which is not this vendor's outstanding work.
     *
     * Optional and additive — omit `hasResponse` and nothing is constrained,
     * so every existing caller is unaffected.
     */
    public function hasResponse($value)
    {
        $wants = filter_var($value, FILTER_VALIDATE_BOOLEAN);

        return $this->when(
            $wants,
            fn ($q) => $q->whereHas(
                'responses',
                fn ($r) => $r->where('replier_type', ReviewResponse::VENDOR_REPLIER_TYPE),
            ),
            fn ($q) => $q->whereDoesntHave(
                'responses',
                fn ($r) => $r->where('replier_type', ReviewResponse::VENDOR_REPLIER_TYPE),
            ),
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
