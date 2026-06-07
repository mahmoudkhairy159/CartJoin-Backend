<?php

namespace Modules\Core\App\Filters;

use EloquentFilter\ModelFilter;

class ContactMessageFilter extends ModelFilter
{


    public function search($search)
    {
        return $this->where(function ($q) use ($search) {
            return $q->where('name', 'LIKE', "%$search%")
                ->orWhere('phone', 'LIKE', "%$search%")
                ->orWhere('email', 'LIKE', "%$search%");
        });
    }


    public function status($status)
    {
        return $this->where('status', $status);
    }

    public function user($user_id)
    {
        return $this->where('user_id', $user_id);
    }
}
