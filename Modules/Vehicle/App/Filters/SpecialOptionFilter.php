<?php

namespace Modules\Vehicle\App\Filters;

use EloquentFilter\ModelFilter;

class SpecialOptionFilter extends ModelFilter
{
    public function search($search)
    {
        return $this->where(function ($q) use ($search) {
            return $q->whereTranslationLike('title', "%$search%")
                ->orWhereTranslationLike('description', "%$search%")
                ->orWhereTranslationLike('slug', "%$search%");
        });
    }

    public function title($title)
    {
        return $this->where(function ($q) use ($title) {
            return $q->whereTranslationLike('title', "%$title%");
        });
    }

    public function description($description)
    {
        return $this->where(function ($q) use ($description) {
            return $q->whereTranslationLike('description', "%$description%");
        });
    }

    public function slug($slug)
    {
        return $this->where(function ($q) use ($slug) {
            return $q->whereTranslationLike('slug', "%$slug%");
        });
    }

    public function status($status)
    {
        return $this->where('status', $status);
    }

    public function order($order)
    {
        return $this->where('order', $order);
    }
}

