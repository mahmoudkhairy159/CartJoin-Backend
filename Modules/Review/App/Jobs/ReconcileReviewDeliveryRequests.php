<?php

declare(strict_types=1);

namespace Modules\Review\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Modules\Review\App\Contracts\ReviewDeliveryInterface;
use Modules\Review\App\Contracts\ReviewDeliveryRepositoryInterface;

final class ReconcileReviewDeliveryRequests implements ShouldQueue
{
    use Dispatchable, Queueable, TenantAwareJob;

    public function __construct(public readonly int $tenantId)
    {
        $this->onQueue('maintenance');
    }

    public function handle(ReviewDeliveryRepositoryInterface $repository, ReviewDeliveryInterface $delivery): void
    {
        if (! config('review.reminders_enabled', false) || ! app()->environment(['local', 'testing'])) {
            return;
        }
        $after = 0;
        do {
            $batch = $repository->due($this->tenantId, $after);
            foreach ($batch as $request) {
                $delivery->deliver($this->tenantId, (int) $request->order_id);
                $after = (int) $request->id;
            }
        } while ($batch->count() === 200);
    }
}
