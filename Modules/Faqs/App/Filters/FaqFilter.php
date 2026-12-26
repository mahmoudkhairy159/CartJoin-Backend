<?php

declare(strict_types=1);

namespace Modules\Faqs\App\Filters;

use App\Support\ListDateRange;
use EloquentFilter\ModelFilter;

class FaqFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereTranslationLike('question', "%$search%")
                ->orWhereTranslationLike('answer', "%$search%")
                ->orWhereHas('faqCategory', function ($q) use ($search) {
                    $q->whereTranslationLike('name', "%$search%")
                        ->orWhereTranslationLike('slug', "%$search%");
                });
        });
    }

    public function tenantId($id): static
    {
        return $this->where('tenant_id', $id);
    }

    public function localizedSearch(string $search): static
    {
        $locale = app()->getLocale();
        $term = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%';

        return $this->whereHas('translations', static function ($query) use ($locale, $term): void {
            $query->where('locale', $locale)->where(static function ($fields) use ($term): void {
                $fields->whereRaw("LOWER(question) LIKE LOWER(?) ESCAPE '!'", [$term])
                    ->orWhereRaw("LOWER(answer) LIKE LOWER(?) ESCAPE '!'", [$term]);
            });
        });
    }

    public function faqCategoryId($id): static
    {
        return $this->where('faq_category_id', $id);
    }

    public function isActive($value = true): static
    {
        return $this->where('is_active', $value);
    }

    public function active($value = true): static
    {
        return $this->where('is_active', $value);
    }

    public function status($status): static
    {
        return $this->where('is_active', $status);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            ListDateRange::apply($this, $dates);
        }

        return $this;
    }
}
