<?php

namespace Modules\Core\App\Filters;

use EloquentFilter\ModelFilter;

class TagFilter extends ModelFilter
{


    public function search($search)
    {
        return $this->where(function ($q) use ($search) {
            return $q->where('name', 'like',"%$search%");
        });
    }


    public function status($status)
    {
        return $this->where('status', $status);
    }
}
