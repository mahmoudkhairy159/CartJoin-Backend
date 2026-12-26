<?php

declare(strict_types=1);

namespace Modules\Notification\App\Repositories;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Surface;
use App\Support\ApiPagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Notification\App\Contracts\NotificationRepositoryInterface;
use Modules\Notification\App\Enums\MarketingTestAcceptanceKind;
use Modules\Notification\App\Enums\NotificationDeliveryStatus;
use Modules\Notification\App\Enums\NotificationUserType;
use Modules\Notification\App\Models\Notification;
use Modules\Notification\App\Models\NotificationCampaign;
use Modules\Notification\App\Models\NotificationDelivery;
use Modules\Notification\App\Models\NotificationSubscription;
use Modules\Notification\App\Models\NotificationTopic;
use Modules\Notification\App\Models\NotificationUser;
use Modules\Notification\App\Support\InboxCategory;
use Modules\Subscription\App\Contracts\BillingNoticeSettingsServiceInterface;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\User\App\Models\User;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use RuntimeException;

class NotificationRepository extends CustomBaseRepository implements NotificationRepositoryInterface
{
    /**
     * In-app notification list uses the database channel pivot only (not fcm/email/sms rows).
     */
    private const IN_APP_CHANNEL = 'database';

    private const INBOX_READ_AT = 'CASE WHEN system_notifications.is_broadcast = 1 THEN snu.read_at ELSE system_notifications.read_at END';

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
        $notification = new Notification($data);
        $this->persistNotice($notification);

        // Save translations to the translation table
        if (! empty($translations)) {
            foreach ($translations as $locale => $translation) {
                $notification->translateOrNew($locale)->title = $translation['title'] ?? '';
                $notification->translateOrNew($locale)->message = $translation['message'] ?? '';
            }
            $this->persistNotice($notification);
        } elseif (! empty($title) || ! empty($message)) {
            // Backward compatibility: if only title/message provided (no translations), save in current locale
            $locale = app()->getLocale() ?? 'en';
            $notification->translateOrNew($locale)->title = $title ?? '';
            $notification->translateOrNew($locale)->message = $message ?? '';
            $this->persistNotice($notification);
        }

        return $notification->fresh();
    }

    public function getUserNotifications(int|string $userId, ?string $userType = null, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = $this->inboxRows($userId, $userType);

        if (isset($filters['read'])) {
            $query->whereRaw(self::INBOX_READ_AT.($filters['read'] ? ' IS NOT NULL' : ' IS NULL'));
        }
        // Inbox always represents available in-app deliveries, including when
        // the broadcast parent summarizes several channels.
        if ((! empty($filters['channel']) && $filters['channel'] !== self::IN_APP_CHANNEL)
            || (! empty($filters['status']) && $filters['status'] !== 'sent')) {
            $query->whereKey([]);
        }
        if (! empty($filters['category'])) {
            InboxCategory::filter($query, $filters['category']);
        }
        if (isset($filters['search']) && $filters['search'] !== '') {
            $term = '%'.mb_strtolower($filters['search']).'%';
            $query->whereHas('translations', function (Builder $translation) use ($term): void {
                $translation->whereRaw('LOWER(title) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(message) LIKE ?', [$term]);
            });
        }

        return $query->orderByDesc('system_notifications.created_at')
            ->orderByDesc('system_notifications.id')
            ->paginate(ApiPagination::limit($perPage));
    }

    public function unreadCount(int|string $userId, ?string $userType = null): int
    {
        return $this->visibleInbox($userId, $userType)->whereRaw(self::INBOX_READ_AT.' IS NULL')->count();
    }

    public function markAsRead(int $notificationId): bool
    {
        $notification = $this->excludePrivateNotices(Notification::query())
            ->where('is_broadcast', 0)
            ->where('channel', self::IN_APP_CHANNEL)
            ->find($notificationId);

        return $notification !== null && ($notification->read_at !== null || $notification->markAsRead());
    }

    public function findForUser(int $notificationId, int|string $userId, ?string $userType = null): ?Notification
    {
        return $this->inboxRows($userId, $userType)->whereKey($notificationId)->first();
    }

    public function markAsReadForUser(int $notificationId, int|string $userId, ?string $userType = null): bool
    {
        $types = $this->normalizeUserTypeIdentifiers($userType);
        $direct = $this->directInbox($userId, $types)->whereKey($notificationId);
        $pivot = $this->pivotInbox($userId, $types)->where('system_notification_id', $notificationId);
        $now = now();

        return (clone $direct)->whereNull('read_at')->update(['read_at' => $now]) > 0
            || (clone $pivot)->whereNull('read_at')->update(['read_at' => $now]) > 0
            || $direct->exists()
            || $pivot->exists();
    }

    public function markAllAsRead(int|string $userId, ?string $userType = null): int
    {
        $types = $this->normalizeUserTypeIdentifiers($userType);
        $now = now();

        return DB::transaction(function () use ($userId, $types, $now): int {
            $direct = $this->directInbox($userId, $types)->whereNull('read_at')->update(['read_at' => $now]);
            $pivot = $this->pivotInbox($userId, $types)->whereNull('read_at')->update(['read_at' => $now]);

            return $direct + $pivot;
        });
    }

    public function dismissForUser(int $notificationId, int|string $userId, ?string $userType = null): bool
    {
        $types = $this->normalizeUserTypeIdentifiers($userType);
        $direct = $this->directInbox($userId, $types, true)->whereKey($notificationId);
        $pivot = $this->pivotInbox($userId, $types, true)->where('system_notification_id', $notificationId);
        $now = now();

        return (clone $direct)->whereNull('dismissed_at')->update(['dismissed_at' => $now]) > 0
            || (clone $pivot)->whereNull('dismissed_at')->update(['dismissed_at' => $now]) > 0
            || $direct->exists()
            || $pivot->exists();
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

    private function inboxRows(int|string $userId, ?string $userType): Builder
    {
        return $this->visibleInbox($userId, $userType)
            ->select('system_notifications.*', 'snu.sent_at as pivot_sent_at')
            ->selectRaw(self::INBOX_READ_AT.' AS inbox_read_at')
            ->selectRaw('? AS inbox_user_type', [$userType])
            ->with(['topic', 'translations']);
    }

    private function visibleInbox(int|string $userId, ?string $userType): Builder
    {
        $types = $this->normalizeUserTypeIdentifiers($userType);
        $direct = $this->directInbox($userId, $types)->select('system_notifications.id');
        $pivot = $this->pivotInbox($userId, $types)
            ->selectRaw('system_notification_id AS parent_id, MAX(read_at) AS read_at, MAX(sent_at) AS sent_at')
            ->groupBy('system_notification_id');

        return Notification::query()
            ->leftJoinSub($pivot, 'snu', 'snu.parent_id', '=', 'system_notifications.id')
            ->where(fn (Builder $visible) => $visible->whereIn('system_notifications.id', $direct)->orWhereNotNull('snu.parent_id'));
    }

    private function directInbox(int|string $userId, array $userTypes, bool $includeDismissed = false): Builder
    {
        $query = Notification::query()
            ->where('system_notifications.is_broadcast', 0)
            ->where('system_notifications.user_id', $userId)
            ->whereIn('system_notifications.user_type', $userTypes)
            ->where('system_notifications.channel', self::IN_APP_CHANNEL)
            ->where('system_notifications.status', 'sent');
        if (! $includeDismissed) {
            $query->whereNull('system_notifications.dismissed_at');
        }

        $this->applyStoreInboxScope($query);
        $this->applyBillingInboxAccess($query, $userId, $userTypes);
        $this->applyOrderDraftInboxAccess($query, $userId, $userTypes);

        return $query;
    }

    private function pivotInbox(int|string $userId, array $userTypes, bool $includeDismissed = false): Builder
    {
        $query = NotificationUser::query()
            ->where('user_id', $userId)
            ->whereIn('user_type', $userTypes)
            ->where('channel', self::IN_APP_CHANNEL)
            ->where('status', 'sent')
            ->whereHas('notification', function (Builder $parent): void {
                $parent->where('system_notifications.is_broadcast', 1);
                $this->applyStoreInboxScope($parent);
                $this->excludePrivateNotices($parent);
            });

        return $includeDismissed ? $query : $query->whereNull('dismissed_at');
    }

    /**
     * Retain typed legacy spellings. Rows with no recorded actor kind cannot
     * safely be attributed because numeric IDs overlap across guards.
     */
    private function normalizeUserTypeIdentifiers(?string $userType): array
    {
        if (NotificationUserType::fromClass($userType) === null) {
            return [];
        }

        $baseName = class_basename($userType);
        $slashName = str_replace('\\', '/', $userType);

        return array_unique([
            $userType,
            Str::lower($userType),
            $slashName,
            Str::lower($slashName),
            $baseName,
            Str::lower($baseName),
            Str::snake($baseName),
            Str::kebab($baseName),
        ]);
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

    private function applyStoreInboxScope(Builder $query): void
    {
        $context = app(TenantContextInterface::class);

        if (in_array($context->surface(), [Surface::CUSTOMER, Surface::TENANT_ADMIN, Surface::VENDOR_ADMIN], true)) {
            $query->where(fn (Builder $scope) => $scope->where('system_notifications.tenant_id', $context->id())
                ->orWhereNull('system_notifications.tenant_id'));
        }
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

    private function persistNotice(Notification $notice): void
    {
        if (! $notice->save()) {
            throw new RuntimeException('Notification was not persisted.');
        }
    }

    public function updateNotice(Notification $notice, array $values): void
    {
        $this->persistNotice($notice->fill($values));
    }

    public function addRecipient(array $attributes): NotificationUser
    {
        $recipient = new NotificationUser($attributes);
        if (! $recipient->save()) {
            throw new RuntimeException('Notification recipient was not persisted.');
        }

        return $recipient;
    }

    public function actor(string $class, int|string $id): ?Model
    {
        return $class::query()->find($id);
    }

    public function customersById(array $ids): Collection
    {
        $class = config('notification.config.user_model') ?? config('notification.user_model') ?? User::class;

        return $class::query()->whereKey($ids)->get()->keyBy('id');
    }

    public function subscriptions(Model $subscriber): Builder
    {
        return NotificationSubscription::query()->where('subscriber_id', $subscriber->id)
            ->where('subscriber_type', get_class($subscriber));
    }

    public function isManagedDelivery(int $id): bool
    {
        return NotificationCampaign::query()->where('system_notification_id', $id)->exists()
            || NotificationDelivery::query()->where('system_notification_id', $id)
                ->whereIn('status', NotificationDeliveryStatus::openValues())->exists();
    }

    public function hasTopicWorkspace(Model $actor, int $tenantId): bool
    {
        return match ($actor::class) {
            User::class => ! $actor->is_guest && $actor->tenantCustomers()
                ->where('tenant_id', $tenantId)->where('is_active', 1)->where('blocked', 0)->exists(),
            TenantAdmin::class => (int) $actor->tenant_id === $tenantId,
            VendorAdmin::class => TenantVendor::query()->where('tenant_id', $tenantId)->where('vendor_id', $actor->vendor_id)
                ->where('status', TenantVendorStatus::APPROVED->value)
                ->whereExists(fn ($vendor) => $vendor->selectRaw('1')->from('vendors')
                    ->whereColumn('vendors.id', 'tenant_vendors.vendor_id')->where('vendors.is_active', 1))->exists(),
            default => false,
        };
    }

    public function visibleTopics(?int $tenantId, bool $canUseTenantTopics): Builder
    {
        return NotificationTopic::query()->where('is_active', 1)
            ->where(function (Builder $query) use ($tenantId, $canUseTenantTopics): void {
                $query->where(fn (Builder $global) => $global->whereIn('type', ['custom', 'system', 'all_users'])
                    ->whereNull('identifier')->where('key', 'not like', 'tenant:%')
                    ->where('key', 'not like', 'role:%')->where('key', 'not like', 'user_type:%'));
                if ($canUseTenantTopics) {
                    $query->orWhere(fn (Builder $scoped) => $scoped->where('type', 'tenant')->where('identifier', (string) $tenantId));
                }
            });
    }

    public function removeDuplicate(Notification|NotificationUser $row): void
    {
        if (! $row->delete()) {
            throw new RuntimeException('Duplicate notification record was not removed.');
        }
    }

    public function reserveTestAcceptance(int $tenantId, string $key, MarketingTestAcceptanceKind $kind, array $payload): bool
    {
        if (DB::transactionLevel() < 1 || app(TenantContextInterface::class)->id() !== $tenantId) {
            throw new \DomainException('Test acceptance requires an active store transaction.');
        }
        $channel = $kind->value;
        if (! preg_match('/^[a-f0-9]{64}$/D', $key)) {
            throw new \DomainException('Invalid test delivery key.');
        }
        $inserted = DB::table('marketing_test_acceptances')->insertOrIgnore(['tenant_id' => $tenantId, 'delivery_key' => $key,
            'channel' => $channel, 'encrypted_payload' => Crypt::encryptString(json_encode($payload + ['is_test' => true], JSON_THROW_ON_ERROR)),
            'accepted_at' => now(), 'expires_at' => now()->addDay()]) === 1;
        if (! $inserted) {
            $receipt = DB::table('marketing_test_acceptances')->where('tenant_id', $tenantId)->where('delivery_key', $key)->lockForUpdate()->first();
            if (! $receipt || (int) $receipt->channel !== $channel) {
                throw new \DomainException('Acceptance identity collision.');
            }
            if (isset($payload['purpose']) && $receipt->encrypted_payload !== null) {
                $retained = json_decode(Crypt::decryptString($receipt->encrypted_payload), true, flags: JSON_THROW_ON_ERROR);
                if (($retained['purpose'] ?? null) !== $payload['purpose']) {
                    throw new \DomainException('Acceptance purpose collision.');
                }
            }
        }

        return $inserted;
    }
}
