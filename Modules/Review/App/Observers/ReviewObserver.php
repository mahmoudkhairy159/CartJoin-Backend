<?php

declare(strict_types=1);

namespace Modules\Review\App\Observers;

use Illuminate\Support\Facades\DB;
use Modules\Review\App\Events\ReviewPublished;
use Modules\Review\App\Models\Review;

final class ReviewObserver
{
    public function created(Review $review): void
    {
        if ((string) $review->status === 'approved') {
            DB::afterCommit(fn () => ReviewPublished::dispatch($review->fresh()));
        }
    }

    public function updated(Review $review): void
    {
        if ($review->wasChanged('status') && (string) $review->status === 'approved') {
            DB::afterCommit(fn () => ReviewPublished::dispatch($review->fresh()));
        }
    }
}
