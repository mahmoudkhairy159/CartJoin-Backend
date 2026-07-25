<?php

namespace Modules\Notification\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Notification\App\Models\Notification;

interface NotificationRepositoryInterface
{
    /**
     * Create a notification (and its translations). Signature is compatible
     * with Prettus\Repository\Contracts\RepositoryInterface::create().
     */
    public function create(array $data): Notification;

    /**
     * Polymorphic-recipient scoped notification list (per-user inbox).
     */
    public function getUserNotifications(int|string $userId, ?string $userType = null, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function markAsRead(int $notificationId): bool;

    public function markAsReadForUser(int $notificationId, int|string $userId, ?string $userType = null): bool;

    public function markAllAsRead(int|string $userId, ?string $userType = null): int;

    public function findForUser(int $notificationId, int|string $userId, ?string $userType = null): ?Notification;

    /**
     * Find a notification by id, optionally eager-loading relations.
     * Signature is compatible with Prettus\Repository\Contracts\RepositoryInterface::find():
     * the first parameter stays untyped and $columns is preserved, with the
     * Notification-specific with/selected/withCount optionals appended.
     *
     * @param  int|string  $id
     * @param  array|string  $columns
     */
    public function find($id, $columns = ['*'], array $with = [], array $selected = [], array $withCount = []): ?Notification;

    /**
     * Paginated, filtered admin listing. Renamed from getAll() because the
     * inherited CustomBaseRepository::getAll() returns an unexecuted Builder
     * with a different parameter shape; this Notification-specific listing
     * returns a LengthAwarePaginator and is what the Admin surface consumes.
     */
    public function listNotifications(
        array $filters = [],
        array $with = [],
        array $selected = [],
        array $withCount = [],
        int $perPage = 10
    ): LengthAwarePaginator;

    /**
     * Update a notification. Signature is compatible with Prettus
     * RepositoryInterface::update(array $attributes, $id).
     *
     * @param  int|string  $id
     * @return bool
     */
    public function update(array $attributes, $id);

    /**
     * Delete a notification. Signature is compatible with Prettus
     * RepositoryInterface::delete($id).
     *
     * @param  int|string  $id
     * @return bool
     */
    public function delete($id);
}
