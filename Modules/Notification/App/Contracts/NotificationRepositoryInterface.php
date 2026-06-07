<?php

namespace Modules\Notification\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Notification\App\Models\Notification;

interface NotificationRepositoryInterface
{
    public function create(array $data): Notification;

    public function getUserNotifications(int|string $userId, ?string $userType = null, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function markAsRead(int $notificationId): bool;

    public function markAsReadForUser(int $notificationId, int|string $userId, ?string $userType = null): bool;

    public function markAllAsRead(int|string $userId, ?string $userType = null): int;

    public function findForUser(int $notificationId, int|string $userId, ?string $userType = null): ?Notification;

    public function find(int $id, array $with = [], array $selected = [], array $withCount = []): ?Notification;

    public function getAll(
        array $filters = [],
        array $with = [],
        array $selected = [],
        array $withCount = [],
        int $perPage = 10
    ): LengthAwarePaginator;

    public function update(int $id, array $data): bool;

    public function delete(int $id): bool;
}
