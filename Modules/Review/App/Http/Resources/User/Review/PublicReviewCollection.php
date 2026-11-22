<?php

declare(strict_types=1);

namespace Modules\Review\App\Http\Resources\User\Review;

final class PublicReviewCollection extends ReviewCollection
{
    public $collects = PublicReviewResource::class;
}
