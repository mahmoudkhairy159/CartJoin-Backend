<?php

declare(strict_types=1);

namespace Modules\Commission\App\Filters;

use EloquentFilter\ModelFilter;

class OrderItemCommissionFilter extends ModelFilter
{
    public $relations = [];

    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('resolution_source', "%$search%")
                ->orWhereHas('vendor', function ($q) use ($search) {
                    $q->whereLike('email', "%$search%")
                        ->orWhereLike('phone', "%$search%")
                        ->orWhereTranslationLike('name', "%$search%");
                })
                ->orWhereHas('tenant', function ($q) use ($search) {
                    $q->whereTranslationLike('name', "%$search%")
                        ->orWhereLike('code', "%$search%");
                });
        });
    }

    /**
     * Picker-oriented search, used only by `commissions/list-dropdown`.
     *
     * `search()` above is the ledger's free-text filter and matches the
     * resolution source and the vendor / tenant names — useful when browsing a
     * list, useless when an operator is trying to pick one specific commission
     * row. Here the only things worth matching are the identifiers actually
     * printed on the option label: the commission id, the order-item id, and
     * the order's human `order_number`.
     *
     * Deliberately a **second** method rather than a change to `search()` —
     * the commission ledger list depends on the existing behaviour.
     *
     * **A bare number is an identifier, and is matched exactly.** It is never
     * also matched as a substring of `order_number`. Order numbers are shaped
     * `001-202601-00042`, so every one of them contains `0`, `1`, `2` and `6`:
     * an unanchored `LIKE '%1%'` on a numeric term returns essentially the
     * whole table, which is the opposite of narrowing. The one order-number
     * match worth keeping for a numeric term is its zero-padded final segment —
     * the part an operator reads off an invoice — anchored as a true suffix
     * (`LIKE '%-00042'`) so `1` cannot match `…-00001`.
     *
     * Anything containing a non-digit is an order number (or a fragment of
     * one) and keeps the ordinary substring match.
     *
     * The whole thing is one nested `where(Closure)` group, so it is ANDed with
     * the `tenantId` / `vendorId` / `currencyId` scope rather than ORed past
     * it — a search can narrow the list, never widen it beyond the scope.
     */
    public function dropdownSearch($search): static
    {
        // Operators copy ids straight off the option label, which prints them
        // as `#91` and `item #5570`.
        $term = ltrim(trim((string) $search), '#');

        if ($term === '') {
            return $this;
        }

        return $this->where(function ($q) use ($term) {
            if (ctype_digit($term)) {
                $q->where('order_item_commissions.id', (int) $term)
                    ->orWhere('order_item_commissions.order_item_id', (int) $term)
                    ->orWhereHas('order', function ($q) use ($term) {
                        // Explicit operator, **not** `whereLike`: eloquent-filter's
                        // `Filterable` trait ships a `scopeWhereLike` that force-wraps
                        // its value in `%…%` (vendor/tucker-eric/eloquentfilter,
                        // Filterable.php:113), and that local scope shadows the query
                        // builder's native `whereLike` on any model using the trait.
                        // Routing through it would silently re-widen this to
                        // `%-42%` — the very unanchored match the exact-id rule
                        // exists to avoid.
                        $q->where('order_number', 'LIKE', "%-{$term}");
                    });

                return;
            }

            $q->whereHas('order', function ($q) use ($term) {
                // Here the wrapping is wanted, so the bare term is passed and
                // `scopeWhereLike` supplies the surrounding `%` itself.
                $q->whereLike('order_number', $term);
            });
        });
    }

    public function tenantId($id)
    {
        return $this->where('tenant_id', (int) $id);
    }

    public function orderId($id)
    {
        return $this->where('order_id', (int) $id);
    }

    public function orderItemId($id)
    {
        return $this->where('order_item_id', (int) $id);
    }

    public function vendorId($id)
    {
        return $this->where('vendor_id', (int) $id);
    }

    public function currencyId($id)
    {
        return $this->where('currency_id', (int) $id);
    }

    public function status($status)
    {
        return $this->where('status', (int) $status);
    }

    public function resolutionSource($source)
    {
        return $this->where('resolution_source', $source);
    }

    public function amountRange($range): static
    {
        if (is_array($range) && count($range) === 2) {
            return $this->whereBetween('commission_amount', $range);
        }

        return $this;
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
