<?php

declare(strict_types=1);

namespace Modules\Review\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Modules\Notification\App\Contracts\NotificationServiceInterface;
use Modules\Order\App\Models\Order;
use Modules\Review\App\Models\Review;
use Modules\User\App\Models\User;

/**
 * Sends the post-delivery review-request reminder (REQ-071-008).
 *
 * Three rules:
 *   1. **Delayed** — released onto the queue with the configured 3-day delay
 *      (doc's Business Rules: "Minimum 3 days after delivery").
 *   2. **Idempotent per order** — a cache lock keyed on the order id means a
 *      re-dispatch of `OrderDelivered` (retry, idempotent transition) never
 *      sends a second reminder.
 *   3. **Skips reviewed lines** — items the user has already reviewed (by
 *      `order_item_id`) are dropped from the reminder.
 */
class SendReviewRequestJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;
    use TenantAwareJob;

    public int $tries = 3;

    public readonly int $tenantId;

    public function __construct(
        public readonly Order $order,
    ) {
        $this->tenantId = (int) $order->tenant_id;
    }

    public function handle(NotificationServiceInterface $notifications): void
    {
        // Delay: the first time this job runs, release it back onto the queue
        // with the 3-day delay so the *next* run actually sends. The cache
        // lock below distinguishes the "schedule" run from the "send" run.
        $delayMinutes = (int) config('review.review_request_delay_minutes', 60 * 24 * 3);
        $lockKey = "review-request-sent:order:{$this->order->id}";

        if (! Cache::has($lockKey)) {
            // Mark as scheduled so a duplicate dispatch during the delay
            // window is a no-op rather than a second delayed send.
            Cache::put($lockKey, 'scheduled', now()->addMinutes($delayMinutes + 5));
            $this->release($delayMinutes * 60);

            return;
        }

        // Second run — actually send. Upgrade the marker so a third
        // dispatch (after the send) is also a no-op.
        if (Cache::get($lockKey) === 'sent') {
            return;
        }

        $user = User::find($this->order->user_id);

        if ($user === null) {
            return;
        }

        // Skip lines the buyer has already reviewed — no point nagging about
        // a product they've already rated.
        $alreadyReviewedItemIds = Review::where('user_id', $this->order->user_id)
            ->where('tenant_id', $this->order->tenant_id)
            ->whereNotNull('order_item_id')
            ->pluck('order_item_id')
            ->all();

        $unreviewed = $this->order->items()
            ->whereNotIn('order_items.id', $alreadyReviewedItemIds)
            ->whereNotNull('product_id')
            ->get();

        if ($unreviewed->isEmpty()) {
            Cache::put($lockKey, 'sent', now()->addYear());

            return;
        }

        $productNames = $unreviewed->pluck('product_name')->take(3)->implode(', ');
        $count = $unreviewed->count();

        $notifications->sendToUser(
            $user,
            trans('review::app.notifications.review-request-title'),
            trans('review::app.notifications.review-request-message', [
                'count' => $count,
                'products' => $productNames,
            ]),
            ['email', 'database'],
            [
                '_notification_tenant_id' => (int) $this->order->tenant_id,
                'tenant_id' => (int) $this->order->tenant_id,
                'order_id' => (int) $this->order->id,
            ],
        );

        Cache::put($lockKey, 'sent', now()->addYear());
    }
}
