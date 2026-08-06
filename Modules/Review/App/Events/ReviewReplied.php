<?php

declare(strict_types=1);

namespace Modules\Review\App\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Modules\Review\App\Models\Review;
use Modules\Review\App\Models\ReviewResponse;

/**
 * Fired after a vendor or tenant reply is posted — the reviewer-facing email
 * notification trigger (REQ-071-009).
 */
final class ReviewReplied
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly Review $review,
        public readonly ReviewResponse $response,
    ) {}
}
