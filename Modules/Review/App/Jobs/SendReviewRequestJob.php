<?php

declare(strict_types=1);

namespace Modules\Review\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Modules\Order\App\Models\Order;
use Modules\Review\App\Contracts\ReviewDeliveryInterface;

/** Durable per-order scheduling and acknowledgement are owned by ReviewDeliveryService. */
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

    public function handle(ReviewDeliveryInterface $delivery): void
    {
        $delivery->deliver($this->tenantId, (int) $this->order->id);
    }
}
