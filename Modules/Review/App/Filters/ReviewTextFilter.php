<?php

declare(strict_types=1);

namespace Modules\Review\App\Filters;

final class ReviewTextFilter extends ReviewFilter
{
    public function hasPhotos(mixed $value): static
    {
        return match (filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)) {
            true => $this->whereHas('images', fn ($images) => $images->publishable()),
            false => $this->whereDoesntHave('images', fn ($images) => $images->publishable()),
            null => $this,
        };
    }

    public function search($search): static
    {
        if (! is_string($search) || trim($search) === '') {
            return $this;
        }

        $text = mb_substr(trim($search), 0, 200);

        return $this->where(fn ($query) => $query->whereLike('title', "%{$text}%")
            ->orWhereLike('body', "%{$text}%"));
    }
}
