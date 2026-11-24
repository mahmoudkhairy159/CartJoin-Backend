<?php

declare(strict_types=1);

namespace Modules\Notification\App\Repositories;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Surface;
use App\Support\ApiPagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Notification\App\Models\Notification;
use Modules\Notification\App\Models\NotificationUser;
use Modules\Subscription\App\Contracts\BillingNoticeSettingsServiceInterface;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\User\App\Models\User;

/**
 * Notification persistence.
 *
 * Following the project convention, repositories have no interface — the
 * Service injects the concrete repository and only the Service is bound to a
 * contract. The inherited CustomBaseRepository supplies the base CRUD
 * (createOne/updateOne/deleteOne/getOneById/getAll); the methods below add the
 * Notification-specific polymorphic-recipient and pivot-table queries.
 */
class NotificationRepository extends CustomBaseRepository
{
    /**
     * In-app notification list uses the database channel pivot only (not fcm/email/sms rows).
     */
    private const IN_APP_CHANNEL = 'database';

    private const PRIVATE_CUSTOMER_TYPES = [Notification::PRIVATE_ORDER_DRAFT_TYPE, Notification::PRIVATE_REVIEW_INVITATION_TYPE];

    private const PRIVATE_TYPES = [Notification::PRIVATE_BILLING_TYPE, Notification::PRIVATE_SUPPORT_TYPE, ...self::PRIVATE_CUSTOMER_TYPES];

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
        $preferredLocale = $data['preferred_locale'] ?? null;
        unset($data['translations'], $data['preferred_locale']);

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
                $userLocale = $preferredLocale ?? $this->getUserLocale($data['user_id'], $data['user_type'] ?? null);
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
            ->leftJoin('system_notification_users as snu', function ($join) use ($userId, $normalizedUserTypes) {
                $join->on('snu.system_notification_id', '=', 'system_notifications.id')
                    ->where('snu.user_id', '=', $userId)
                    ->where('snu.channel', '=', self::IN_APP_CHANNEL);
                if ($normalizedUserTypes) {
                    $join->whereIn('snu.user_type', $normalizedUserTypes);
                }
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

        return $query->paginate(ApiPagination::limit($perPage));
    }

    public function markAsRead(int $notificationId): bool
    {
        $notification = $this->excludePrivateNotices(Notification::query())->find($notificationId);

        if (! $notification) {
            return false;
        }

        return $notification->markAsRead();
    }

    public function markAsReadForUser(int $notificationId, int|string $userId, ?string $userType = null): bool
    {
        if (($this->isStoreInbox() || $this->isPrivateNotice($notificationId))
            && $this->findForUser($notificationId, $userId, $userType) === null) {
            return false;
        }

        $normalizedUserTypes = $this->normalizeUserTypeIdentifiers($userType);

        $directNotificationQuery = Notification::query()
            ->where('id', $notificationId)
            ->where('user_id', $userId);

        $this->applyUserTypeFilter($directNotificationQuery, 'user_type', $normalizedUserTypes);

        $directNotification = $directNotificationQuery->first();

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
            ->leftJoin('system_notification_users as snu', function ($join) use ($userId, $normalizedUserTypes) {
                $join->on('snu.system_notification_id', '=', 'system_notifications.id')
                    ->where('snu.user_id', '=', $userId)
                    ->where('snu.channel', '=', self::IN_APP_CHANNEL);
                if ($normalizedUserTypes) {
                    $join->whereIn('snu.user_type', $normalizedUserTypes);
                }
            })
            ->where('system_notifications.id', $notificationId);

        $query = $this->applyUserScope($query, $userId, $normalizedUserTypes)
            ->with(['topic', 'translations']);

        $notification = $query->first();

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

        if ($this->isStoreInbox()) {
            $this->applyCustomerStore($directQuery);
        }
        $this->applyBillingInboxAccess($directQuery, $userId, $normalizedUserTypes);
        $this->applyOrderDraftInboxAccess($directQuery, $userId, $normalizedUserTypes);
        $affectedDirect = $directQuery->update(['read_at' => $now]);

        $pivotQuery = NotificationUser::query()
            ->where('user_id', $userId)
            ->whereNull('read_at')
            ->where('channel', self::IN_APP_CHANNEL);

        $this->applyUserTypeFilter($pivotQuery, 'user_type', $normalizedUserTypes);

        $allowed = Notification::query()->select('id');
        if ($this->isStoreInbox()) {
            $this->applyCustomerStore($allowed);
        }
        $pivotQuery->whereIn('system_notification_id', $this->excludePrivateNotices($allowed));
        $affectedPivot = $pivotQuery->update(['read_at' => $now, 'status' => 'sent']);

        return $affectedDirect + $affectedPivot;
    }

    /**
     * Fetch one notification by id with optional eager-loading.
     *
     * Overrides CustomBaseRepository::getOneById() only to guarantee that
     * `translations` is always loaded — every Notification resource reads
     * translated title/message, so an un-eager-loaded read is always an N+1.
     */
    public function getOneById(int $id, array $with = [], array $selected = [], array $withCount = []): ?Notification
    {
        if ($this->isPrivateNotice($id)) {
            return null;
        }
        if (! in_array('translations', $with, true)) {
            $with[] = 'translations';
        }

        return parent::getOneById($id, $with, $selected, $withCount);
    }

    public function isPrivateNotice(int $id): bool
    {
        return Notification::query()->whereKey($id)->whereIn('type', self::PRIVATE_TYPES)->exists();
    }

    /**
     * Aggregate delivery/read counters for the Admin statistics endpoint.
     *
     * One query instead of six independent COUNT()s. Aliases avoid the
     * reserved word `read` so the SQL stays portable across MySQL, SQLite
     * and PostgreSQL; the public payload keys are restored below.
     *
     * @return array{total:int,sent:int,pending:int,failed:int,read:int,unread:int}
     */
    public function statistics(): array
    {
        $row = $this->excludePrivateNotices($this->model->newQuery())
            ->selectRaw(
                'COUNT(*) AS total_count, '.
                "SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) AS sent_count, ".
                "SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending_count, ".
                "SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) AS failed_count, ".
                'SUM(CASE WHEN read_at IS NOT NULL THEN 1 ELSE 0 END) AS read_count, '.
                'SUM(CASE WHEN read_at IS NULL THEN 1 ELSE 0 END) AS unread_count'
            )
            ->first();

        return [
            'total' => (int) ($row->total_count ?? 0),
            'sent' => (int) ($row->sent_count ?? 0),
            'pending' => (int) ($row->pending_count ?? 0),
            'failed' => (int) ($row->failed_count ?? 0),
            'read' => (int) ($row->read_count ?? 0),
            'unread' => (int) ($row->unread_count ?? 0),
        ];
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
        $query = $this->excludePrivateNotices(Notification::query());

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

        return $query->filter($filters)->orderByDesc('created_at')->paginate(ApiPagination::limit($perPage));
    }

    /**
     * Replace a notification's translations for the supplied locales.
     *
     * @param  array<string, array{title?: string, message?: string}>  $translations
     */
    public function syncTranslations(int $id, array $translations): bool
    {
        $notification = $this->model->newQuery()->find($id);

        if (! $notification) {
            return false;
        }

        foreach ($translations as $locale => $translation) {
            $notification->translateOrNew($locale)->title = $translation['title'] ?? '';
            $notification->translateOrNew($locale)->message = $translation['message'] ?? '';
        }

        return $notification->save();
    }

    /**
     * Apply combined direct/pivot user scope to the base query.
     */
    protected function applyUserScope(Builder $query, int|string $userId, array $userTypes): Builder
    {
        if ($this->isStoreInbox()) {
            $this->applyCustomerStore($query);
        }
        $this->applyBillingInboxAccess($query, $userId, $userTypes);
        $this->applyOrderDraftInboxAccess($query, $userId, $userTypes);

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

    private function isStoreInbox(): bool
    {
        return in_array(app(TenantContextInterface::class)->surface(), [Surface::CUSTOMER, Surface::TENANT_ADMIN, Surface::VENDOR_ADMIN], true);
    }

    private function applyCustomerStore(Builder $query): void
    {
        $tenantId = app(TenantContextInterface::class)->id();
        $query->where(fn ($q) => $q->where('system_notifications.tenant_id', $tenantId)->orWhereNull('system_notifications.tenant_id'));
    }

    private function applyBillingInboxAccess(Builder $query, int|string $userId, array $userTypes): void
    {
        $context = app(TenantContextInterface::class);
        if ($context->surface() !== Surface::TENANT_ADMIN || $context->id() === null
            || (int) auth('tenant-api')->id() !== (int) $userId
            || ! in_array(TenantAdmin::class, $userTypes, true)
            || ! app()->bound(BillingNoticeSettingsServiceInterface::class)
            || ! app(BillingNoticeSettingsServiceInterface::class)->canReceive($context->id(), (int) $userId)) {
            $this->excludeBilling($query);

            return;
        }
        $query->where(function (Builder $visibility) use ($context, $userId): void {
            $this->excludeBilling($visibility)->orWhere(fn (Builder $billing) => $billing
                ->where('system_notifications.type', Notification::PRIVATE_BILLING_TYPE)
                ->where('system_notifications.tenant_id', $context->id())
                ->where('system_notifications.user_id', $userId)
                ->where('system_notifications.user_type', TenantAdmin::class));
        });
    }

    private function excludeBilling(Builder $query): Builder
    {
        return $query->where(fn (Builder $scope) => $scope->whereNull('system_notifications.type')
            ->orWhere('system_notifications.type', '!=', Notification::PRIVATE_BILLING_TYPE));
    }

    private function applyOrderDraftInboxAccess(Builder $query, int|string $userId, array $userTypes): void
    {
        $context = app(TenantContextInterface::class);
        $tenantId = $context->id();
        $isBuyer = $context->surface() === Surface::CUSTOMER && $tenantId !== null
            && (int) auth('user-api')->id() === (int) $userId && in_array(User::class, $userTypes, true);

        $query->where(function (Builder $visibility) use ($isBuyer, $tenantId, $userId): void {
            $visibility->whereNull('system_notifications.type')
                ->orWhereNotIn('system_notifications.type', self::PRIVATE_CUSTOMER_TYPES);
            if ($isBuyer) {
                $visibility->orWhere(fn (Builder $draft) => $draft
                    ->whereIn('system_notifications.type', self::PRIVATE_CUSTOMER_TYPES)
                    ->where('system_notifications.tenant_id', $tenantId)
                    ->where('system_notifications.user_id', $userId)
                    ->where('system_notifications.user_type', User::class));
            }
        });
    }

    private function excludePrivateNotices(Builder $query): Builder
    {
        return $query->where(fn (Builder $scope) => $scope->whereNull('system_notifications.type')
            ->orWhereNotIn('system_notifications.type', self::PRIVATE_TYPES));
    }
}
