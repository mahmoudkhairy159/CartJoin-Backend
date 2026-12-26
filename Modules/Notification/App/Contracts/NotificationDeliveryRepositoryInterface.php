<?php

declare(strict_types=1);

namespace Modules\Notification\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\Notification\App\Enums\NotificationDeliveryStatus as Status;
use Modules\Notification\App\Models\NotificationDelivery;

interface NotificationDeliveryRepositoryInterface
{
    public function record(string $key, array $attributes): NotificationDelivery;

    public function lock(int $id): ?NotificationDelivery;

    public function due(): Builder;

    public function stale(): Builder;

    public function byNotification(int $notificationId): Builder;

    public function byCampaign(int $campaignId): Builder;

    public function startAttempt(NotificationDelivery $delivery, string $destinationKey): int;

    public function reserveDestinations(int $deliveryId, array $destinationKeys): void;

    public function suppressUnavailableDestinations(int $deliveryId, array $eligibleKeys): void;

    public function finishAttempt(int $attemptId, Status $status, ?string $reason = null, ?string $reference = null): void;

    public function expireInFlightAttempts(int $deliveryId): void;

    public function lastAttemptOutcomes(int $deliveryId): Collection;
}
