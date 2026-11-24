<?php

declare(strict_types=1);

namespace Modules\Notification\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Modules\Notification\App\Repositories\NotificationPushEndpointRepository;
use Modules\Notification\App\Services\NotificationDeliveryService;

final class ReconcileNotificationDeliveries implements RunsWithoutTenancy, ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 120;

    public function handle(NotificationDeliveryService $deliveries, NotificationPushEndpointRepository $endpoints): void
    {
        $deliveries->reconcile();
        $endpoints->pruneExpired();
    }
}
