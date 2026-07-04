<?php

declare(strict_types=1);

namespace Modules\Wishlist\App\Filters;

use EloquentFilter\ModelFilter;

class WishlistItemFilter extends ModelFilter
{
    public function wishlistId($id)
    {
        return $this->where('wishlist_id', $id);
    }

    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function variantId($id)
    {
        return $this->where('variant_id', $id);
    }
}
