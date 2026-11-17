<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Filters;

use EloquentFilter\ModelFilter;

final class SubscriptionPlanFilter extends ModelFilter
{
    public function search(string $value)
    {
        return $this->whereTranslationLike('name', '%'.$value.'%');
    }
}
