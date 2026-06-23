<?php

declare(strict_types=1);

namespace Modules\Promotion\App\Filters;

use EloquentFilter\ModelFilter;

class PromotionRuleFilter extends ModelFilter
{
    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function promotionId($id)
    {
        return $this->where('promotion_id', $id);
    }

    public function conditionType($type)
    {
        return $this->where('condition_type', $type);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
