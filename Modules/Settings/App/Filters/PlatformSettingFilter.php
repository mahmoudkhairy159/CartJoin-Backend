<?php

declare(strict_types=1);

namespace Modules\Settings\App\Filters;

use EloquentFilter\ModelFilter;

class PlatformSettingFilter extends ModelFilter
{
    public function search(string $search): static
    {
        return $this->where(function ($query) use ($search) {
            $query->where('key', 'like', "%{$search}%")
                ->orWhere('display_name', 'like', "%{$search}%");
        });
    }

    public function key(string $key): static
    {
        return $this->where('key', $key);
    }

    public function section(string $section): static
    {
        return $this->where('section', $section);
    }

    public function type(string $type): static
    {
        return $this->where('type', $type);
    }

    /**
     * @param  array<int, string>  $dates
     */
    public function createdBetween($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
