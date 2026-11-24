<?php

declare(strict_types=1);

namespace Modules\Notification\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Modules\Notification\App\Services\NotificationDeliveryService;

final class SendNotificationJob implements RunsWithoutTenancy, ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 45;

    public int $uniqueFor = 300;

    public function __construct(public int $deliveryId)
    {
        $this->onQueue('default');
    }

    public function uniqueId(): int
    {
        return $this->deliveryId ?? 0;
    }

    public function handle(NotificationDeliveryService $deliveries): void
    {
        // Jobs queued before delivery records existed can contain stale raw addresses.
        if (isset($this->deliveryId)) {
            $deliveries->deliver($this->deliveryId);
        }
    }
}
