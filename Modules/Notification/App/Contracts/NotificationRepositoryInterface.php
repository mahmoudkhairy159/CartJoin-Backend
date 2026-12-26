<?php

declare(strict_types=1);

namespace Modules\Notification\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\Notification\App\Enums\MarketingTestAcceptanceKind;
use Modules\Notification\App\Models\Notification;
use Modules\Notification\App\Models\NotificationUser;

interface NotificationRepositoryInterface extends CrudRepositoryInterface
{
    public function create(array $data): Notification;

    public function getUserNotifications(int|string $userId, ?string $userType = null, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function unreadCount(int|string $userId, ?string $userType = null): int;

    public function markAsRead(int $notificationId): bool;

    public function findForUser(int $notificationId, int|string $userId, ?string $userType = null): ?Notification;

    public function markAsReadForUser(int $notificationId, int|string $userId, ?string $userType = null): bool;

    public function markAllAsRead(int|string $userId, ?string $userType = null): int;

    public function dismissForUser(int $notificationId, int|string $userId, ?string $userType = null): bool;

    public function isPrivateNotice(int $id): bool;

    public function statistics(): array;

    public function listNotifications(
        array $filters = [],
        array $with = [],
        array $selected = [],
        array $withCount = [],
        int $perPage = 10
    ): LengthAwarePaginator;

    public function syncTranslations(int $id, array $translations): bool;

    public function updateNotice(Notification $notice, array $values): void;

    public function addRecipient(array $attributes): NotificationUser;

    public function actor(string $class, int|string $id): ?Model;

    public function customersById(array $ids): Collection;

    public function subscriptions(Model $subscriber): Builder;

    public function isManagedDelivery(int $id): bool;

    public function hasTopicWorkspace(Model $actor, int $tenantId): bool;

    public function visibleTopics(?int $tenantId, bool $canUseTenantTopics): Builder;

    public function removeDuplicate(Notification|NotificationUser $row): void;

    public function reserveTestAcceptance(int $tenantId, string $key, MarketingTestAcceptanceKind $kind, array $payload): bool;
}
