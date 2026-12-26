<?php

declare(strict_types=1);

namespace Modules\Notification\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\Notification\App\Models\Notification;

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
}
