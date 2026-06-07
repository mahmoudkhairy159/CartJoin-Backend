<?php

namespace Modules\Admin\App\Filters;

use EloquentFilter\ModelFilter;

class RolesFilter extends ModelFilter
{


    public function search($search)
    {
        return $this->where(function ($q) use ($search) {
            return $q->whereTranslationLike('name', "%$search%");
        });
    }
    public function canControlAnyContract($canControlAnyContract)
    {
        return $this->where('can_control_any_contract', $canControlAnyContract);
    }
}
