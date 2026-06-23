<?php

declare(strict_types=1);

namespace Modules\Promotion\App\Filters;

use EloquentFilter\ModelFilter;

class PromotionRewardFilter extends ModelFilter
{
    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function promotionId($id)
    {
        return $this->where('promotion_id', $id);
    }

    public function rewardType($type)
    {
        return $this->where('reward_type', $type);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
