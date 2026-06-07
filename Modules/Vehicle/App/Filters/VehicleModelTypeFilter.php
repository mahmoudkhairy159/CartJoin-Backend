<?php

namespace Modules\Vehicle\App\Filters;

use EloquentFilter\ModelFilter;

class VehicleModelTypeFilter extends ModelFilter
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

    public function vehicleModel($model)
    {
        return $this->where(function ($q) use ($model) {
            return $q->where('vehicle_model_id', $model);
        });
    }

    public function brand($brand)
    {
        return $this->where(function ($q) use ($brand) {
            return $q->where('vehicle_brand_id', $brand);
        });
    }
    public function status($status)
    {
        return $this
            ->where('status', $status)
            ->whereHas('brand', function ($q) use ($status) {
                $q->where('status', 1);
            })
            ->whereHas('model', function ($q) use ($status) {
                $q->where('status', 1);
            });
    }
}
