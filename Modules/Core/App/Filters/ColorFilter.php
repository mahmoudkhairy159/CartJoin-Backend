<?php

namespace Modules\Core\App\Filters;

use EloquentFilter\ModelFilter;
use Illuminate\Database\Eloquent\Builder;

class ColorFilter extends ModelFilter
{
    /**
     * Filter by color title
     *
     * @param  string  $title
     * @return Builder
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
     * @param  string  $code
     * @return Builder
     */
    public function code($code)
    {
        return $this->where('code', 'LIKE', "%{$code}%");
    }
}
