<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\App\Filters;

use EloquentFilter\ModelFilter;

class RecommendationExclusionFilter extends ModelFilter
{
    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function productId($id)
    {
        return $this->where('product_id', $id);
    }

    public function scope($scope)
    {
        return $this->where('scope', (int) $scope);
    }
}
