<?php

declare(strict_types=1);

namespace Modules\Review\App\Http\Requests\User\Review;

use Modules\Review\App\Http\Requests\ReviewFiltersRequest;

final class ListPublicReviewsRequest extends ReviewFiltersRequest
{
    public function rules(): array
    {
        return [...$this->listRules(), ...$this->ratingRules()];
    }

    public function after(): array
    {
        return [];
    }
}
