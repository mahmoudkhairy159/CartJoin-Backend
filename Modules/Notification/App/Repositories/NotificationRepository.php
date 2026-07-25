<?php

namespace Modules\Notification\App\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Notification\App\Contracts\NotificationRepositoryInterface;
use Modules\Notification\App\Models\Notification;
use Modules\Notification\App\Models\NotificationUser;

class NotificationRepository extends CustomBaseRepository implements NotificationRepositoryInterface
{
    /**
     * In-app notification list uses the database channel pivot only (not fcm/email/sms rows).
     */
    private const IN_APP_CHANNEL = 'database';

    /**
     * Constitution Principle II: every repository MUST extend the project's
     * Prettus-based CustomBaseRepository.
     */
    public function model(): string
    {
        return Notification::class;
    }

    /**
     * Notifications have no uploaded file fields; declaring an empty map keeps
     * CustomBaseRepository's createOne/updateOne/deleteOne from looking for one.
     */
    protected function fileFields(): array
    {
        return [];
    }

    public function create(array $data): Notification
    {
        // Extract translations if provided
        $translations = $data['translations'] ?? [];
        unset($data['translations']);

        // Extract title and message (these will be used as default/fallback values)
        // Treat empty strings as null
        $title = ! empty($data['title']) ? $data['title'] : null;
        $message = ! empty($data['message']) ? $data['message'] : null;

        // Determine which title/message to save in the notification record
        // Priority: user's locale > provided title/message > first translation
        if (! empty($translations)) {
            // If translations exist, use user's preferred locale or fallback
            if (isset($data['user_id'])) {
                // Get user's preferred language for single-user notifications
                $userLocale = $this->getUserLocale($data['user_id'], $data['user_type'] ?? null);
                $fallbackLocale = config('app.fallback_locale', 'en');

                // Extract title/message from translations based on user's locale
                // Prioritize translations over empty title/message
                $localizedTitle = $translations[$userLocale]['title']
                    ?? $translations[$fallbackLocale]['title']
                    ?? (reset($translations)['title'] ?? '')
                    ?? $title
                    ?? '';
                $localizedMessage = $translations[$userLocale]['message']
                    ?? $translations[$fallbackLocale]['message']
                    ?? (reset($translations)['message'] ?? '')
                    ?? $message
                    ?? '';

                $data['title'] = $localizedTitle;
                $data['message'] = $localizedMessage;
            } else {
                // For broadcast notifications, use first translation or provided title/message
                $firstTranslation = reset($translations);
                $data['title'] = $firstTranslation['title'] ?? $title ?? '';
                $data['message'] = $firstTranslation['message'] ?? $message ?? '';
            }
        } else {
            // No translations provided, use direct title/message
            $data['title'] = $title ?? '';
            $data['message'] = $message ?? '';
        }

        // Create notification
        $notification = Notification::create($data);

        // Save translations to the translation table
        if (! empty($translations)) {
            foreach ($translations as $locale => $translation) {
                $notification->translateOrNew($locale)->title = $translation['title'] ?? '';
                $notification->translateOrNew($locale)->message = $translation['message'] ?? '';
            }
            $notification->save();
        } elseif (! empty($title) || ! empty($message)) {
            // Backward compatibility: if only title/message provided (no translations), save in current locale
            $locale = app()->getLocale() ?? 'en';
            $notification->translateOrNew($locale)->title = $title ?? '';
            $notification->translateOrNew($locale)->message = $message ?? '';
            $notification->save();
        }

        return $notification->fresh();
    }

    public function getUserNotifications(int|string $userId, ?string $userType = null, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $normalizedUserTypes = $this->normalizeUserTypeIdentifiers($userType);

        $query = Notification::query()
            ->select('system_notifications.*', 'snu.read_at as pivot_read_at')
            ->leftJoin('system_notification_users as snu', function ($join) {
                $join->on('snu.system_notification_id', '=', 'system_notifications.id')
                    ->where('snu.channel', '=', self::IN_APP_CHANNEL);
            });

        $query = $this->applyUserScope($query, $userId, $normalizedUserTypes);

        $query->where(function (Builder $q) {
            $q->where('system_notifications.channel', self::IN_APP_CHANNEL)
                ->orWhereNotNull('snu.id');
        });

        if (array_key_exists('read', $filters)) {
            if ($filters['read']) {
                $query->where(function ($q) {
                    $q->whereNotNull('system_notifications.read_at')->orWhereNotNull('snu.read_at');
                });
            } else {
                $query->whereNull('system_notifications.read_at')->whereNull('snu.read_at');
            }
        }

        if (! empty($filters['channel'])) {
            $query->where('system_notifications.channel', $filters['channel']);
        }
        if (! empty($filters['status'])) {
            $query->where('system_notifications.status', $filters['status']);
        }
        if (! empty($filters['search'])) {
            $term = '%'.mb_strtolower($filters['search']).'%';
            $query->where(function ($q) use ($term) {
                $q->whereRaw('LOWER(system_notifications.title) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(system_notifications.message) LIKE ?', [$term]);
            });
        }

        $query->with(['topic', 'translations'])->orderByDesc('system_notifications.created_at');

        return $query->paginate($perPage);
    }

    public function markAsRead(int $notificationId): bool
    {
        $notification = Notification::find($notificationId);

        if (! $notification) {
            return false;
        }

        return $notification->markAsRead();
    }

    public function markAsReadForUser(int $notificationId, int|string $userId, ?string $userType = null): bool
    {
        $normalizedUserTypes = $this->normalizeUserTypeIdentifiers($userType);

        $directNotificationQuery = Notification::query()
            ->where('id', $notificationId)
            ->where('user_id', $userId);

        $this->applyUserTypeFilter($directNotificationQuery, 'user_type', $normalizedUserTypes);

        $directNotification = $directNotificationQuery->first();

        if (! $directNotification && $userType !== null) {
            $directNotification = Notification::query()
                ->where('id', $notificationId)
                ->where('user_id', $userId)
                ->first();
        }

        if ($directNotification) {
            if ($directNotification->read_at) {
                return true;
            }

            return $directNotification->markAsRead();
        }

        $pivotQuery = NotificationUser::query()
            ->where('system_notification_id', $notificationId)
            ->where('user_id', $userId)
            ->where('channel', self::IN_APP_CHANNEL);

        $this->applyUserTypeFilter($pivotQuery, 'user_type', $normalizedUserTypes);

        $pivotNotification = $pivotQuery->first();

        if (! $pivotNotification && $userType !== null) {
            $pivotNotification = NotificationUser::query()
                ->where('system_notification_id', $notificationId)
                ->where('user_id', $userId)
                ->where('channel', self::IN_APP_CHANNEL)
                ->first();
        }

        if (! $pivotNotification) {
            return false;
        }

        $pivotNotification->read_at = $pivotNotification->read_at ?? now();

        if ($pivotNotification->status !== 'sent') {
            $pivotNotification->status = 'sent';
        }

        return $pivotNotification->save();
    }

    public function findForUser(int $notificationId, int|string $userId, ?string $userType = null): ?Notification
    {
        $normalizedUserTypes = $this->normalizeUserTypeIdentifiers($userType);

        $query = Notification::query()
            ->select('system_notifications.*', 'snu.read_at as pivot_read_at')
            ->leftJoin('system_notification_users as snu', function ($join) use ($userId) {
                $join->on('snu.system_notification_id', '=', 'system_notifications.id')
                    ->where('snu.user_id', '=', $userId)
                    ->where('snu.channel', '=', self::IN_APP_CHANNEL);
            })
            ->where('system_notifications.id', $notificationId);

        $query = $this->applyUserScope($query, $userId, $normalizedUserTypes)
            ->with(['topic', 'translations']);

        $notification = $query->first();

        if (! $notification && $userType) {
            $fallbackQuery = Notification::query()
                ->select('system_notifications.*', 'snu.read_at as pivot_read_at')
                ->leftJoin('system_notification_users as snu', function ($join) use ($userId) {
                    $join->on('snu.system_notification_id', '=', 'system_notifications.id')
                        ->where('snu.user_id', '=', $userId)
                        ->where('snu.channel', '=', self::IN_APP_CHANNEL);
                })
                ->where('system_notifications.id', $notificationId);

            $notification = $this->applyUserScope($fallbackQuery, $userId, [])
                ->with(['topic', 'translations'])
                ->first();
        }

        return $notification;
    }

    public function markAllAsRead(int|string $userId, ?string $userType = null): int
    {
        $now = now();

        $normalizedUserTypes = $this->normalizeUserTypeIdentifiers($userType);

        $directQuery = Notification::query()
            ->where('user_id', $userId)
            ->whereNull('read_at')
            ->where('channel', self::IN_APP_CHANNEL);

        $this->applyUserTypeFilter($directQuery, 'user_type', $normalizedUserTypes);

        $affectedDirect = $directQuery->update(['read_at' => $now]);

        $pivotQuery = NotificationUser::query()
            ->where('user_id', $userId)
            ->whereNull('read_at')
            ->where('channel', self::IN_APP_CHANNEL);

        $this->applyUserTypeFilter($pivotQuery, 'user_type', $normalizedUserTypes);

        $affectedPivot = $pivotQuery->update(['read_at' => $now, 'status' => 'sent']);

        return $affectedDirect + $affectedPivot;
    }

    /**
     * Find a notification by id with optional eager-loading. Signature is
     * compatible with Prettus BaseRepository::find($id, $columns).
     *
     * @param  int|string  $id
     * @param  array|string  $columns
     */
    public function find($id, $columns = ['*'], array $with = [], array $selected = [], array $withCount = []): ?Notification
    {
        $query = Notification::query();

        if (! empty($selected)) {
            $query->select($selected);
        } else {
            $query->select('*');
        }

        // Always load translations
        if (! in_array('translations', $with)) {
            $with[] = 'translations';
        }

        foreach ($with as $relation) {
            $query->with($relation);
        }

        foreach ($withCount as $relation) {
            $query->withCount($relation);
        }

        return $query->find($id);
    }

    /**
     * Paginated, filtered admin listing (renamed from getAll()).
     *
     * The inherited CustomBaseRepository::getAll() returns an unexecuted Builder
     * with a different parameter shape; this Notification-specific listing
     * returns a LengthAwarePaginator, which is what the Admin surface consumes.
     */
    public function listNotifications(
        array $filters = [],
        array $with = [],
        array $selected = [],
        array $withCount = [],
        int $perPage = 10
    ): LengthAwarePaginator {
        $query = Notification::query();

        if ($with) {
            // Build safe relations list - filter out nested relations that might cause errors
            $safeWith = [];
            $hasUsersUser = false;

            foreach ($with as $relation) {
                // For nested relations with polymorphic models, we need to be careful
                if (str_contains($relation, 'users.user.tenant')) {
                    // Load users.user with nested relations using callback to handle polymorphic
                    if (! $hasUsersUser) {
                        $safeWith[] = 'users.user';
                        $hasUsersUser = true;
                    }
                    // We'll handle nested relations in a callback below
                } elseif (str_contains($relation, 'user.tenant')) {
                    // For single user, load with callback
                    if (! in_array('user', $safeWith)) {
                        $safeWith[] = 'user';
                    }
                    // We'll handle nested relations in a callback below
                } else {
                    $safeWith[] = $relation;
                }
            }

            // Load base relations
            $query->with($safeWith);

            // Load nested relations with callbacks that handle polymorphic relations.
            if (in_array('users.user', $safeWith) || $hasUsersUser) {
                $query->with(['users.user' => function ($userQuery) use ($with) {
                    $nested = [];
                    if (in_array('users.user.tenant', $with)) {
                        $nested[] = 'tenant';
                    }
                    if (! empty($nested)) {
                        $userQuery->with($nested);
                    }
                }]);
            }

            if (in_array('user', $safeWith)) {
                $query->with(['user' => function ($userQuery) use ($with) {
                    $nested = [];
                    if (in_array('user.tenant', $with)) {
                        $nested[] = 'tenant';
                    }
                    if (! empty($nested)) {
                        $userQuery->with($nested);
                    }
                }]);
            }
        }
        if ($withCount) {
            $query->withCount($withCount);
        }
        if ($selected) {
            $query->select($selected);
        }

        return $query->filter($filters)->orderByDesc('created_at')->paginate($perPage);
    }

    /**
     * Update a notification. Signature compatible with Prettus
     * BaseRepository::update(array $attributes, $id).
     *
     * @param  int|string  $id
     */
    public function update(array $attributes, $id): bool
    {
        $notification = Notification::find($id);

        if (! $notification) {
            return false;
        }

        return $notification->update($attributes);
    }

    /**
     * Delete a notification. Signature compatible with Prettus
     * BaseRepository::delete($id).
     *
     * @param  int|string  $id
     */
    public function delete($id): bool
    {
        $notification = Notification::find($id);

        if (! $notification) {
            return false;
        }

        return $notification->delete();
    }

    /**
     * Apply combined direct/pivot user scope to the base query.
     */
    protected function applyUserScope(Builder $query, int|string $userId, array $userTypes): Builder
    {
        return $query->where(function (Builder $userQuery) use ($userId, $userTypes) {
            $userQuery->where(function (Builder $direct) use ($userId, $userTypes) {
                $direct->where('system_notifications.user_id', $userId);
                $this->applyUserTypeFilter($direct, 'system_notifications.user_type', $userTypes);
            })->orWhere(function (Builder $pivot) use ($userId, $userTypes) {
                $pivot->where('snu.user_id', $userId);
                $this->applyUserTypeFilter($pivot, 'snu.user_type', $userTypes);
            });
        });
    }

    /**
     * Normalize the various representations of a user type.
     */
    protected function normalizeUserTypeIdentifiers(?string $userType): array
    {
        if ($userType === null) {
            return [];
        }

        $baseName = class_basename($userType);

        $candidates = [
            $userType,
            Str::lower($userType),
            str_replace('\\', '/', $userType),
            Str::lower(str_replace('\\', '/', $userType)),
        ];

        if ($baseName && $baseName !== $userType) {
            $candidates[] = $baseName;
        }

        if ($baseName) {
            $candidates[] = Str::lower($baseName);
            $candidates[] = Str::snake($baseName);
            $candidates[] = Str::kebab($baseName);
        }

        $candidates = array_filter($candidates, static fn ($value) => $value !== '');
        $candidates[] = null;

        return array_values(array_unique($candidates, SORT_REGULAR));
    }

    /**
     * Apply user type filtering across stored representations.
     */
    protected function applyUserTypeFilter(Builder $query, string $column, array $userTypes): void
    {
        if (empty($userTypes)) {
            return;
        }

        $nonNullTypes = array_filter($userTypes, static fn ($type) => $type !== null);
        $includeNull = in_array(null, $userTypes, true);

        $query->where(function (Builder $typeQuery) use ($column, $nonNullTypes, $includeNull) {
            if (! empty($nonNullTypes)) {
                $typeQuery->whereIn($column, $nonNullTypes);
            }

            if ($includeNull) {
                if (! empty($nonNullTypes)) {
                    $typeQuery->orWhereNull($column);
                } else {
                    $typeQuery->whereNull($column);
                }
            }
        });
    }

    /**
     * Get user's preferred locale
     */
    protected function getUserLocale(int|string $userId, ?string $userType): string
    {
        if ($userType) {
            $userClass = $userType;
            if (class_exists($userClass)) {
                $user = $userClass::find($userId);
                if ($user && isset($user->preferable_language)) {
                    return $user->preferable_language;
                }
            }
        }

        return app()->getLocale() ?? config('app.locale', 'en');
    }
}
