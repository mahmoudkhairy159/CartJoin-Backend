<?php

namespace Modules\Core\App\Filters;

use EloquentFilter\ModelFilter;

class ColorFilter extends ModelFilter
{
    /**
     * Filter by color title
     *
     * @param string $title
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function title($title)
    {
        return $this->whereHas('translations', function ($query) use ($title) {
            $query->where('title', 'LIKE', "%{$title}%");
        });
    }

    /**
     * Filter by color code
     *
     * @param string $code
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function code($code)
    {
        return $this->where('code', 'LIKE', "%{$code}%");
    }
}
