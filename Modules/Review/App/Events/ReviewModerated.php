<?php

declare(strict_types=1);

namespace Modules\Review\App\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Modules\Review\App\Enums\ReviewStatus;
use Modules\Review\App\Models\Review;

/**
 * Fired after a moderation decision (approve/reject/hide) — the
 * reviewer-facing notification outcome (REQ-071-009). Carries the from/to
 * statuses and whether the outcome is the approved state, plus the optional
 * recorded reason.
 */
final class ReviewModerated
{
    use Dispatchable, SerializesModels;

    public readonly int $revision;

    public function __construct(
        public readonly Review $review,
        public readonly ?ReviewStatus $from,
        public readonly ReviewStatus $to,
        public readonly bool $approved,
        public readonly ?string $reason = null,
    ) {
        $this->revision = $review->revision;
    }
}
