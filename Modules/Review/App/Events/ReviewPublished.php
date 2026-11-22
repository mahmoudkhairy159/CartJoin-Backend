<?php

declare(strict_types=1);

namespace Modules\Review\App\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Modules\Review\App\Models\Review;

final class ReviewPublished
{
    use Dispatchable, SerializesModels;

    public readonly int $revision;

    public function __construct(public readonly Review $review)
    {
        $this->revision = (int) ($review->revision ?? 1);
    }
}
