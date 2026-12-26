<?php

declare(strict_types=1);

namespace Modules\Notification\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Modules\Notification\App\Enums\NotificationDeliveryStatus as Status;
use Modules\Notification\App\Models\Notification;
use Modules\Notification\App\Models\NotificationCampaign;
use Modules\Notification\App\Models\NotificationDelivery;
use Modules\User\App\Models\User;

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

    public function suppressEmail(int $tenantId, string $hash): void;

    public function recipient(NotificationDelivery $delivery): ?Model;

    public function pairedInbox(NotificationDelivery $delivery): Builder;

    public function frequencyLimited(NotificationDelivery $delivery): bool;

    public function campaign(NotificationDelivery $delivery, bool $lock): ?NotificationCampaign;

    public function subscribed(int $topicId, Model $actor, string $channel): bool;

    public function lockBuyer(int $id): ?User;

    public function emailSuppressed(int $tenantId, string $hash): bool;

    public function notice(NotificationDelivery $delivery): Builder;

    public function projectRecipient(NotificationDelivery $delivery, array $legacy): void;

    public function cancelPending(int $campaignId): int;

    public function failCancelledRecipients(Builder $rows, int $id): void;

    public function recipientStatuses(Notification $notification): Collection;

    public function lockCampaignNotice(int $campaignId, int $noticeId): ?Notification;

    public function summary(int $notificationId): Collection;

    public function updateDelivery(NotificationDelivery $delivery, array $values): void;
}
