<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\App\Filters;

use EloquentFilter\ModelFilter;

class ProductRelationFilter extends ModelFilter
{
    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function productId($id)
    {
        return $this->where('product_id', $id);
    }

    public function relatedProductId($id)
    {
        return $this->where('related_product_id', $id);
    }

    public function type($type)
    {
        return $this->where('type', (int) $type);
    }

    public function placement($placement)
    {
        if ($placement === null || $placement === '') {
            return $this;
        }

        return $this->where('placement', (int) $placement);
    }
}
