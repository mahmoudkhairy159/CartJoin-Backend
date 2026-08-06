<?php

declare(strict_types=1);

namespace Modules\Review\App\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Modules\Review\App\Models\Review;

/**
 * Fired after a review is submitted (REQ-071-009). A pending review notifies
 * the tenant admin to moderate; an auto-approved one publishes immediately.
 */
final class ReviewSubmitted
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly Review $review) {}
}
