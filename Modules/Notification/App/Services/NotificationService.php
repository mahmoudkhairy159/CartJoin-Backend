<?php

declare(strict_types=1);

namespace Modules\Notification\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Modules\Admin\App\Models\Admin;
use Modules\Notification\App\Contracts\NotificationServiceInterface;
use Modules\Notification\App\Contracts\SmsTransportInterface;
use Modules\Notification\App\Enums\NotificationDeliveryStatus;
use Modules\Notification\App\Enums\NotificationTarget;
use Modules\Notification\App\Enums\NotificationType;
use Modules\Notification\App\Enums\NotificationUserType;
use Modules\Notification\App\Models\Notification;
use Modules\Notification\App\Models\NotificationCampaign;
use Modules\Notification\App\Models\NotificationDelivery;
use Modules\Notification\App\Models\NotificationSubscription;
use Modules\Notification\App\Models\NotificationTopic as ModelsNotificationTopic;
use Modules\Notification\App\Models\NotificationUser;
use Modules\Notification\App\Repositories\NotificationRepository;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\User\App\Models\User;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\TenantVendor;

class NotificationService implements NotificationServiceInterface
{
    public function __construct(
        protected NotificationRepository $repository,
        protected NotificationDeliveryService $delivery,
    ) {}

    /*
    |--------------------------------------------------------------------------
    | Read / management surface
    |--------------------------------------------------------------------------
    |
    | Controllers talk to the module exclusively through these methods, so no
    | controller ever touches the Repository or an Eloquent model directly
    | (Controller -> Service -> Repository -> Model).
    |
    */

    /**
     * Paginated, filtered admin listing.
     */
    public function listNotifications(
        array $filters = [],
        array $with = [],
        array $selected = [],
        array $withCount = [],
        int $perPage = 15
    ): LengthAwarePaginator {
        return $this->repository->listNotifications($filters, $with, $selected, $withCount, $perPage);
    }

    /**
     * Fetch a single notification for the admin surface.
     */
    public function getNotification(int $id, array $with = []): ?Notification
    {
        return $this->repository->getOneById($id, $with);
    }

    /**
     * Update a notification and, when supplied, replace its translations.
     * Both writes happen in one transaction so a translation failure cannot
     * leave the parent row updated on its own.
     *
     * @param  array<string, array{title?: string, message?: string}>  $translations
     * @return Notification|null The refreshed notification, or null when the update failed.
     */
    public function updateNotification(int $id, array $attributes, array $translations = [], array $with = []): ?Notification
    {
        if ($this->repository->isPrivateNotice($id) || $this->isManagedDelivery($id)) {
            return null;
        }
        $updated = DB::transaction(function () use ($id, $attributes, $translations) {
            if (! empty($attributes) && ! $this->repository->updateOne($attributes, $id)) {
                return false;
            }

            if (! empty($translations)) {
                return $this->repository->syncTranslations($id, $translations);
            }

            return true;
        });

        return $updated ? $this->repository->getOneById($id, $with) : null;
    }

    public function deleteNotification(int $id): bool
    {
        return ! $this->repository->isPrivateNotice($id) && ! $this->isManagedDelivery($id)
            && (bool) $this->repository->deleteOne($id);
    }

    private function isManagedDelivery(int $id): bool
    {
        return NotificationCampaign::query()->where('system_notification_id', $id)->exists()
            || NotificationDelivery::query()->where('system_notification_id', $id)
                ->whereIn('status', NotificationDeliveryStatus::openValues())->exists();
    }

    /**
     * Mark a notification read from the admin surface (no recipient scoping).
     *
     * @return Notification|null The refreshed notification, or null when it does not exist.
     */
    public function markNotificationAsRead(int $id, array $with = []): ?Notification
    {
        if (! $this->repository->markAsRead($id)) {
            return null;
        }

        return $this->repository->getOneById($id, $with);
    }

    /**
     * Aggregate delivery/read counters for the admin dashboard.
     *
     * @return array{total:int,sent:int,pending:int,failed:int,read:int,unread:int}
     */
    public function getStatistics(): array
    {
        return $this->repository->statistics();
    }

    public function getDeliverySummary(int $notificationId): array
    {
        $rows = NotificationDelivery::query()->where('system_notification_id', $notificationId)
            ->selectRaw('channel, status, COUNT(*) as total')
            ->groupBy('channel', 'status')->get();
        $overdue = NotificationDelivery::query()->where('system_notification_id', $notificationId)
            ->whereIn('status', NotificationDeliveryStatus::openValues())->where('available_at', '<', now()->subMinutes(5))->count();

        return [
            'channels' => $rows->groupBy(fn (NotificationDelivery $row) => $row->channel->label())
                ->map(fn ($entries) => $entries->mapWithKeys(fn ($entry) => [$entry->status->label() => (int) $entry->total])->all())->all(),
            'overdue' => $overdue,
        ];
    }

    public function storeBillingInbox(int $tenantId, int $recipientId, array $translations, string $locale): void
    {
        $this->repository->create([
            'tenant_id' => $tenantId,
            'user_id' => $recipientId,
            'user_type' => TenantAdmin::class,
            'channel' => 'database',
            'status' => 'sent',
            'type' => Notification::PRIVATE_BILLING_TYPE,
            'data' => ['type' => Notification::PRIVATE_BILLING_TYPE, 'url' => '/subscription'],
            'translations' => $translations,
            'preferred_locale' => $locale,
        ]);
    }

    public function storeFlashSaleInbox(int $tenantId, Model $recipient, int $campaignId, array $translations, string $url): void
    {
        $this->repository->create([
            'tenant_id' => $tenantId,
            'user_id' => $recipient->getKey(),
            'user_type' => $recipient::class,
            'channel' => 'database',
            'status' => 'sent',
            'sent_at' => now(),
            'type' => 'custom',
            'data' => ['type' => 'flash_sale', 'flash_sale_id' => $campaignId, 'url' => $url],
            'translations' => $translations,
            'preferred_locale' => $recipient->preferable_language ?? 'en',
        ]);
    }

    public function storeFeatureReleaseInbox(int $tenantId, int $recipientId, int $noticeId, array $translations): void
    {
        $this->repository->create([
            'tenant_id' => $tenantId,
            'user_id' => $recipientId,
            'user_type' => TenantAdmin::class,
            'channel' => 'database',
            'status' => 'sent',
            'sent_at' => now(),
            'type' => 'custom',
            'data' => ['type' => 'feature_release', 'notice_id' => $noticeId],
            'translations' => $translations,
        ]);
    }

    public function storeOrderDraftInbox(int $tenantId, User $recipient, array $translations, string $locale, string $url): void
    {
        $this->repository->create([
            'tenant_id' => $tenantId,
            'user_id' => $recipient->getKey(),
            'user_type' => User::class,
            'channel' => 'database',
            'status' => 'sent',
            'sent_at' => now(),
            'type' => Notification::PRIVATE_ORDER_DRAFT_TYPE,
            'data' => ['type' => Notification::PRIVATE_ORDER_DRAFT_TYPE, 'url' => $url],
            'translations' => $translations,
            'preferred_locale' => $locale,
        ]);
    }

    public function storeSupportTicketInbox(?int $tenantId, string $recipientType, int $recipientId, int $ticketId, string $event, array $translations): void
    {
        $this->repository->create([
            'tenant_id' => $tenantId,
            'user_id' => $recipientId,
            'user_type' => $recipientType,
            'channel' => 'database',
            'status' => 'sent',
            'sent_at' => now(),
            'type' => Notification::PRIVATE_SUPPORT_TYPE,
            'data' => ['type' => Notification::PRIVATE_SUPPORT_TYPE, 'support_ticket_id' => $ticketId, 'event' => $event],
            'translations' => $translations,
        ]);
    }

    /**
     * Recipient-scoped inbox listing.
     */
    public function getInbox(int|string $userId, ?string $userType = null, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->repository->getUserNotifications($userId, $userType, $filters, $perPage);
    }

    /**
     * Recipient-scoped single notification read. Returns null when the
     * notification does not exist OR does not belong to this recipient —
     * callers surface both as 404 so recipients cannot be enumerated.
     */
    public function findInboxNotification(int $id, int|string $userId, ?string $userType = null): ?Notification
    {
        return $this->repository->findForUser($id, $userId, $userType);
    }

    public function markInboxNotificationAsRead(int $id, int|string $userId, ?string $userType = null): bool
    {
        return $this->repository->markAsReadForUser($id, $userId, $userType);
    }

    public function markInboxAsRead(int|string $userId, ?string $userType = null): int
    {
        return $this->repository->markAllAsRead($userId, $userType);
    }

    public function getInboxUnreadCount(int|string $userId, ?string $userType = null): int
    {
        return $this->repository->unreadCount($userId, $userType);
    }

    public function dismissInboxNotification(int $id, int|string $userId, ?string $userType = null): bool
    {
        return $this->repository->dismissForUser($id, $userId, $userType);
    }

    /**
     * Active, subscribable topics for the tenant/user surfaces.
     *
     * @param  array{type?: string|null, search?: string|null}  $filters
     * @return array<int, array<string, mixed>>
     */
    public function getActiveTopics(array $filters = []): array
    {
        $query = $this->visibleTopics();

        if (! empty($filters['type'])) {
            $query->where('type', $filters['type']);
        }

        if (! empty($filters['search'])) {
            $term = '%'.mb_strtolower($filters['search']).'%';
            $query->whereRaw('LOWER(name) LIKE ?', [$term]);
        }

        return $query
            ->orderBy('name')
            ->get(['id', 'key', 'name', 'description', 'type', 'identifier', 'is_system', 'metadata'])
            ->map(fn (ModelsNotificationTopic $topic) => [
                'id' => $topic->id,
                'key' => $topic->key,
                'name' => $topic->name,
                'description' => $topic->description,
                'type' => $topic->type,
                'identifier' => $topic->identifier,
                'is_system' => (bool) $topic->is_system,
                'metadata' => $topic->metadata ?? [],
                'channels' => ['database'],
            ])
            ->values()
            ->all();
    }

    /**
     * Send via specific driver (queued)
     *
     * @param  string  $channel  The notification channel (database, email, sms, fcm)
     * @param  string|array  $to  The recipient(s) - can be a single value or array for FCM tokens
     * @param  string  $title  Notification title
     * @param  string  $message  Notification message
     * @param  array  $data  Additional data
     */
    public function send(string $channel, string|array $to, string $title, string $message, array $data = [], ?string $target = null): void
    {
        // This compatibility entry point accepts a destination, but delivery
        // resolves it from a current actor instead of trusting the supplied value.
        $class = $data['user_type'] ?? null;
        $id = $data['user_id'] ?? null;
        if (! is_string($class) || NotificationUserType::fromClass($class) === null || ! $id) {
            throw new \InvalidArgumentException('A typed notification recipient is required.');
        }

        $actor = $class::query()->find($id);
        if ($actor) {
            $this->sendToUser($actor, $title, $message, [$channel], $data, $target);
        }
    }

    /**
     * Send system notification with translations
     */
    public function sendSystemNotification(
        NotificationType $type,
        Model $user,
        array $replacements = [],
        array $channels = ['database'],
        array $data = [],
        ?string $target = null
    ): void {
        $titleKey = "notification::system.{$type->value}.title";
        $messageKey = "notification::system.{$type->value}.message";

        $supportedLocales = $this->getSupportedLocales();
        $translations = $this->buildSystemNotificationTranslations(
            $type,
            $replacements,
            $supportedLocales,
            $titleKey,
            $messageKey
        );

        $userLocale = $user->preferable_language ?? App::getLocale() ?? config('app.locale', 'en');
        $fallbackLocale = config('app.fallback_locale', 'en');

        $title = $translations[$userLocale]['title']
            ?? ($translations[$fallbackLocale]['title'] ?? reset($translations)['title']);
        $message = $translations[$userLocale]['message']
            ?? ($translations[$fallbackLocale]['message'] ?? reset($translations)['message']);

        // Determine target if not provided (handle as custom notification)
        if ($target === null) {
            $userType = get_class($user);
            $target = $this->determineNotificationTarget($userType, [$user->id]);
        }

        $this->sendToUser($user, $title, $message, $channels, array_merge($data, [
            'type' => $type->value,
            'user_type' => get_class($user),
            'translations' => $translations,
        ]), $target);
    }

    /**
     * Send custom notification
     */
    public function sendCustomNotification(
        Model $user,
        string $title,
        string $message,
        array $channels = ['database'],
        array $data = [],
        ?string $target = null
    ): void {
        $this->sendToUser($user, $title, $message, $channels, array_merge($data, [
            'type' => NotificationType::CUSTOM->value,
            'user_type' => get_class($user),
        ]), $target);
    }

    /**
     * Send to a single user across multiple channels
     */
    public function sendToUser(Model $user, string $title, string $message, array $channels = ['database'], array $data = [], ?string $target = null): void
    {
        if (NotificationUserType::fromClass($user::class) === null) {
            throw new \InvalidArgumentException('Unsupported notification recipient.');
        }

        if (in_array('database', $channels, true) && in_array('fcm', $channels, true)) {
            $this->sendBroadcast([$user], $title, $message, $channels, $data, $target);

            return;
        }

        DB::transaction(function () use ($user, $title, $message, $channels, $data, $target): void {
            foreach (array_unique($channels) as $channel) {
                $notification = $this->createDeliveryNotice($user, $title, $message, $channel, $data, $target);
                $delivery = $this->delivery->record(
                    $notification,
                    $channel,
                    $user,
                    purpose: $data['_notification_purpose'] ?? null,
                    sourceKey: $data['_notification_source_key'] ?? null,
                );
                if ((int) $delivery->system_notification_id !== (int) $notification->id) {
                    $notification->delete();
                }
            }
        });
    }

    private function createDeliveryNotice(
        Model $actor,
        string $title,
        string $message,
        string $channel,
        array $data,
        ?string $target,
        bool $broadcast = false,
    ): Notification {
        $tenantId = app(TenantContextInterface::class)->id();
        $requestedScope = isset($data['_notification_tenant_id']) ? (int) $data['_notification_tenant_id'] : null;
        if ($tenantId !== null && $requestedScope !== null && $tenantId !== $requestedScope) {
            throw new \DomainException('Notification intent does not match the current store.');
        }
        $tenantId ??= $requestedScope;
        $translations = $data['translations'] ?? [];
        $type = $data['type'] ?? NotificationType::CUSTOM->value;
        $topicId = $data['topic_id'] ?? null;
        $data = array_diff_key($data, array_flip([
            '_notification_tenant_id', '_notification_purpose', '_notification_source_key',
            '_original_fcm_tokens', 'translations', 'to', 'user_id', 'user_type', 'is_broadcast',
            'title', 'message', 'topic_id', 'type', 'notification_id',
        ]));
        if ($channel === 'sms' && app(SmsTransportInterface::class)->isTest()) {
            $data['delivery_mode'] = 'test_local_outbox';
        }

        return $this->repository->create([
            'tenant_id' => $tenantId,
            'topic_id' => $topicId,
            'user_id' => $broadcast ? null : $actor->getKey(),
            'user_type' => $actor::class,
            'type' => $type,
            'target' => $target,
            'channel' => $channel,
            'data' => $data,
            'status' => 'pending',
            'is_broadcast' => $broadcast,
            'title' => $title,
            'message' => $message,
            'translations' => $translations,
        ]);
    }

    /**
     * Send to multiple users (array of user models or IDs)
     *
     * @param  bool  $useBroadcast  If true, creates a single notification with pivot table entries (recommended for large broadcasts)
     */
    public function sendToUsers(array $users, string $title, string $message, array $channels = ['database'], array $data = [], ?string $target = null, bool $useBroadcast = false): void
    {
        if ($useBroadcast && count($users) >= 1) {
            // Use broadcast mode: single notification + pivot table (works for 1 or more recipients)
            $this->sendBroadcast($users, $title, $message, $channels, $data, $target);
        } else {
            // Legacy mode: create separate notification for each user
            $userClass = config('notification.config.user_model')
                ?? config('notification.user_model')
                ?? User::class;

            foreach ($users as $user) {
                // If it's an ID, fetch the user
                if (is_numeric($user)) {
                    $user = $userClass::find($user);
                }

                // If it's a model instance, use it directly
                if ($user instanceof Model) {
                    $this->sendToUser($user, $title, $message, $channels, $data, $target);
                }
            }
        }
    }

    /**
     * Send broadcast notification to multiple users (uses pivot table)
     */
    protected function sendBroadcast(array $users, string $title, string $message, array $channels = ['database'], array $data = [], ?string $target = null): void
    {
        $actors = collect($users)->map(fn ($user) => $user instanceof Model
            ? $user
            : User::query()->find($user))
            ->filter(fn ($actor) => $actor && NotificationUserType::fromClass($actor::class) !== null)
            ->unique(fn (Model $actor) => $actor::class.':'.$actor->getKey())
            ->values();
        $channels = array_values(array_unique($channels));
        if ($actors->isEmpty() || $channels === []) {
            return;
        }

        DB::transaction(function () use ($actors, $title, $message, $channels, $data, $target): void {
            $notification = $this->createDeliveryNotice(
                $actors->first(), $title, $message, in_array('database', $channels, true) ? 'database' : $channels[0], $data, $target, true,
            );
            $recordedActors = 0;
            foreach ($actors as $actor) {
                $recorded = false;
                foreach ($channels as $channel) {
                    $recipient = NotificationUser::create([
                        'system_notification_id' => $notification->id,
                        'user_id' => $actor->getKey(),
                        'user_type' => $actor::class,
                        'channel' => $channel,
                        'status' => 'pending',
                    ]);
                    $delivery = $this->delivery->record(
                        $notification,
                        $channel,
                        $actor,
                        (int) $recipient->id,
                        $data['_notification_purpose'] ?? null,
                        $data['_notification_source_key'] ?? null,
                    );
                    if ((int) $delivery->system_notification_id === (int) $notification->id) {
                        $recorded = true;
                    } else {
                        $recipient->delete();
                    }
                }
                $recordedActors += (int) $recorded;
            }
            if ($recordedActors > 0) {
                $notification->update(['recipients_count' => $recordedActors]);
            } else {
                $notification->delete();
            }
        });
    }

    /**
     * Send to all users in a tenant.
     */
    public function sendToTenant(int $tenantId, string $title, string $message, array $channels = ['database'], array $data = [], ?string $target = null): void
    {
        $userClass = config('notification.user_model', User::class);

        $userClass::whereHas('tenantCustomers', fn ($q) => $q->where('tenant_customers.tenant_id', $tenantId)->where('tenant_customers.is_active', 1)->where('tenant_customers.blocked', 0))
            ->chunk(500, function ($users) use ($title, $message, $channels, $data, $target, $tenantId) {
                $data['_notification_tenant_id'] = $tenantId;
                foreach ($users as $user) {
                    $this->sendToUser($user, $title, $message, $channels, $data, $target);
                }
            });
    }

    /**
     * Send to users by user type
     */
    public function sendToUserType(int $userType, string $title, string $message, array $channels = ['database'], array $data = []): void
    {
        $userClass = config('notification.user_model', User::class);

        $userClass::where('type', $userType)
            ->chunk(500, function ($users) use ($title, $message, $channels, $data) {
                foreach ($users as $user) {
                    $this->sendToUser($user, $title, $message, $channels, $data);
                }
            });
    }

    /**
     * Send to all users subscribed to a topic (enhanced with dynamic topic resolution + database subscriptions)
     */
    public function sendToTopic(string $topic, string $title, string $message, array $channels = ['database'], array $data = [])
    {
        $catalogue = $this->visibleTopics()->where('key', $topic)->firstOrFail();
        $tenantId = app(TenantContextInterface::class)->id();
        $channels = array_intersect($channels, ['database']);

        $catalogue->activeSubscriptions()->with('subscriber')->chunkById(200, function ($subscriptions) use (
            $catalogue, $tenantId, $channels, $title, $message, $data
        ): void {
            foreach ($subscriptions as $subscription) {
                $actor = $subscription->subscriber;
                if (! $actor || ! $this->canUseTopic($catalogue, $actor)) {
                    continue;
                }
                $selected = array_intersect($channels, $subscription->channels ?? ['database']);
                $this->sendToUser($actor, $title, $message, $selected, array_replace($data, [
                    '_notification_tenant_id' => $tenantId,
                    'topic_id' => $catalogue->id,
                ]));
            }
        });
    }

    /**
     * Send to all users with a specific role
     */
    public function sendToRole(string $role, string $title, string $message, array $channels = ['database'], array $data = [])
    {
        $userClass = config('notification.user_model', User::class);

        // Try spatie/laravel-permission first
        if (method_exists($userClass, 'role')) {
            $users = $userClass::role($role)->get();
        } else {
            // Fallback: if roles are stored differently, adjust this query
            $users = $userClass::whereHas('roles', fn ($q) => $q->where('name', $role))->get();
        }

        foreach ($users as $user) {
            $this->sendToUser($user, $title, $message, $channels, $data);
        }
    }

    /**
     * Broadcast to all users in the system
     */
    public function broadcast(string $title, string $message, array $channels = ['database'], array $data = [])
    {
        $this->sendToAllSystemUsers($title, $message, $channels, $data);
    }

    /**
     * Send to all users in the system
     */
    public function sendToAllSystemUsers(string $title, string $message, array $channels = ['database', 'fcm'], array $data = []): void
    {
        $userClass = config('notification.user_model', User::class);

        $userClass::chunk(500, function ($users) use ($title, $message, $channels, $data) {
            foreach ($users as $user) {
                $this->sendToUser($user, $title, $message, $channels, $data);
            }
        });
    }

    protected function getSystemNotificationTitle(NotificationType $type, array $replacements = []): string
    {
        $titles = [
            NotificationType::CUSTOMER_CREATED->value => 'Customer Created',
            NotificationType::CUSTOMER_UPDATED->value => 'Customer Updated',
            NotificationType::CUSTOMER_ACTIVATED->value => 'Customer Activated',
            NotificationType::CUSTOMER_DEACTIVATED->value => 'Customer Deactivated',
            NotificationType::TENANT_CREATED->value => 'Tenant Created',
            NotificationType::TENANT_UPDATED->value => 'Tenant Updated',
            NotificationType::PAYMENT_RECEIVED->value => 'Payment Received',
            NotificationType::PAYMENT_FAILED->value => 'Payment Failed',
            NotificationType::SYSTEM_ANNOUNCEMENT->value => 'System Announcement',
            NotificationType::SYSTEM_UPDATE->value => 'System Update',
        ];

        return $titles[$type->value] ?? 'Notification';
    }

    /**
     * Get system notification message (fallback)
     */
    protected function getSystemNotificationMessage(NotificationType $type, array $replacements = []): string
    {
        $messages = [
            NotificationType::CUSTOMER_CREATED->value => 'A new customer has been created.',
            NotificationType::CUSTOMER_UPDATED->value => 'Customer details have been updated.',
            NotificationType::CUSTOMER_ACTIVATED->value => 'Customer account has been activated.',
            NotificationType::CUSTOMER_DEACTIVATED->value => 'Customer account has been deactivated.',
            NotificationType::TENANT_CREATED->value => 'A new tenant has been created.',
            NotificationType::TENANT_UPDATED->value => 'Tenant details have been updated.',
            NotificationType::PAYMENT_RECEIVED->value => 'Payment has been received.',
            NotificationType::PAYMENT_FAILED->value => 'Payment has failed.',
            NotificationType::SYSTEM_ANNOUNCEMENT->value => 'There is a new system announcement.',
            NotificationType::SYSTEM_UPDATE->value => 'System has been updated.',
        ];

        $message = $messages[$type->value] ?? 'You have a new notification.';

        // Replace placeholders
        foreach ($replacements as $key => $value) {
            $message = str_replace(":{$key}", $value, $message);
        }

        return $message;
    }

    /**
     * Subscribe a recipient to a topic and report the resulting state.
     *
     * @return array{topic_key: string, channels: array|null, was_already_subscribed: bool}
     */
    public function subscribe($subscriber, string $topicKey, ?array $channels = null): array
    {
        $wasSubscribed = $this->isSubscribedToTopic($subscriber, $topicKey);

        $this->subscribeToTopic($subscriber, $topicKey, $channels);

        $topic = $this->visibleTopics()->where('key', $topicKey)->first();
        $subscription = NotificationSubscription::where('subscriber_id', $subscriber->id)
            ->where('subscriber_type', get_class($subscriber))
            ->where('topic_id', $topic?->id)
            ->first();

        return [
            'topic_key' => $topicKey,
            'channels' => $subscription?->channels ?? $channels,
            'was_already_subscribed' => $wasSubscribed,
        ];
    }

    /**
     * Unsubscribe a recipient from a topic and report the prior state.
     *
     * @return array{topic_key: string, was_subscribed: bool}
     */
    public function unsubscribe($subscriber, string $topicKey): array
    {
        $wasSubscribed = $this->isSubscribedToTopic($subscriber, $topicKey);

        $this->unsubscribeFromTopic($subscriber, $topicKey);

        return [
            'topic_key' => $topicKey,
            'was_subscribed' => $wasSubscribed,
        ];
    }

    /**
     * Subscribe a user to a topic
     */
    public function subscribeToTopic($subscriber, string $topicKey, ?array $channels = null): void
    {
        $topic = $this->visibleTopics()->where('key', $topicKey)->first();
        abort_unless($topic && $this->canUseTopic($topic, $subscriber), 404);

        NotificationSubscription::subscribe(
            $subscriber,
            $topic->id,
            $channels === null ? ['database'] : array_values(array_intersect($channels, ['database']))
        );
    }

    /**
     * Unsubscribe a user from a topic
     */
    public function unsubscribeFromTopic($subscriber, string $topicKey): void
    {
        $topic = $this->visibleTopics()->where('key', $topicKey)->first();

        abort_unless($topic && $this->canUseTopic($topic, $subscriber), 404);
        NotificationSubscription::unsubscribe($subscriber, $topic->id);
    }

    /**
     * Check if user is subscribed to a topic
     */
    public function isSubscribedToTopic($subscriber, string $topicKey): bool
    {
        $topic = $this->visibleTopics()->where('key', $topicKey)->first();

        if (! $topic || ! $this->canUseTopic($topic, $subscriber)) {
            return false;
        }

        return NotificationSubscription::isSubscribed($subscriber, $topic->id);
    }

    /**
     * Get all subscriptions for a subscriber
     */
    public function getUserSubscriptions($subscriber): array
    {
        $subscriptions = NotificationSubscription::where('subscriber_id', $subscriber->id)
            ->where('subscriber_type', get_class($subscriber))
            ->where('is_active', true)
            ->whereIn('topic_id', $this->visibleTopics()->select('id'))
            ->with('topic')
            ->get();

        return $subscriptions->filter(fn ($subscription) => $subscription->topic
            && $this->canUseTopic($subscription->topic, $subscriber)
        )->values()->map(function ($subscription) {
            return [
                'topic_key' => $subscription->topic->key,
                'topic_name' => $subscription->topic->name,
                'channels' => $subscription->channels,
                'subscribed_at' => $subscription->subscribed_at,
            ];
        })->toArray();
    }

    private function visibleTopics(): Builder
    {
        $context = app(TenantContextInterface::class);
        $tenantId = $context->id();
        $canUseTenantTopics = $tenantId !== null;
        $guard = match ($context->surface()) {
            \App\Enums\Tenancy\Surface::CUSTOMER => 'user-api',
            \App\Enums\Tenancy\Surface::TENANT_ADMIN => 'tenant-api',
            \App\Enums\Tenancy\Surface::VENDOR_ADMIN => 'vendor-api',
            default => null,
        };
        if ($guard !== null) {
            $actor = auth($guard)->user();
            $canUseTenantTopics = $actor instanceof Model && $tenantId !== null && $this->hasTopicWorkspace($actor, $tenantId);
        }

        return ModelsNotificationTopic::query()->where('is_active', 1)
            ->where(function (Builder $query) use ($tenantId, $canUseTenantTopics): void {
                $query->where(fn (Builder $global) => $global->whereIn('type', ['custom', 'system', 'all_users'])
                    ->whereNull('identifier')->where('key', 'not like', 'tenant:%')
                    ->where('key', 'not like', 'role:%')->where('key', 'not like', 'user_type:%'));
                if ($canUseTenantTopics) {
                    $query->orWhere(fn (Builder $scoped) => $scoped->where('type', 'tenant')->where('identifier', (string) $tenantId));
                }
            });
    }

    private function canUseTopic(ModelsNotificationTopic $topic, Model $actor): bool
    {
        if (NotificationUserType::fromClass($actor::class) === null || ! $actor->is_active || $actor->blocked) {
            return false;
        }
        $tenantId = app(TenantContextInterface::class)->id();

        return $topic->type !== 'tenant' || ($tenantId !== null
            && (string) $tenantId === $topic->identifier && $this->hasTopicWorkspace($actor, $tenantId));
    }

    private function hasTopicWorkspace(Model $actor, int $tenantId): bool
    {
        return match ($actor::class) {
            User::class => ! $actor->is_guest && $actor->tenantCustomers()
                ->where('tenant_id', $tenantId)->where('is_active', 1)->where('blocked', 0)->exists(),
            TenantAdmin::class => (int) $actor->tenant_id === $tenantId,
            VendorAdmin::class => TenantVendor::query()->where('tenant_id', $tenantId)->where('vendor_id', $actor->vendor_id)
                ->where('status', TenantVendorStatus::APPROVED->value)->exists(),
            default => false,
        };
    }

    /**
     * Determine available locales for notification translations.
     */
    protected function getSupportedLocales(): array
    {
        $configuredLocales = array_keys(config('laravellocalization.supportedLocales', []));
        $fallbackCandidates = array_filter([
            App::getLocale(),
            config('app.locale'),
            config('app.fallback_locale', 'en'),
        ]);

        $locales = array_values(array_unique(array_filter(array_merge($configuredLocales, $fallbackCandidates))));

        return ! empty($locales) ? $locales : ['en'];
    }

    /**
     * Build translations for system notifications across supported locales.
     *
     * @param  array<int, string>  $locales
     * @return array<string, array{title: string, message: string}>
     */
    protected function buildSystemNotificationTranslations(
        NotificationType $type,
        array $replacements,
        array $locales,
        string $titleKey,
        string $messageKey
    ): array {
        $translations = [];

        foreach ($locales as $locale) {
            $title = Lang::get($titleKey, $replacements, $locale);
            $message = Lang::get($messageKey, $replacements, $locale);

            if ($title === $titleKey) {
                $title = $this->getSystemNotificationTitle($type, $replacements);
            }

            if ($message === $messageKey) {
                $message = $this->getSystemNotificationMessage($type, $replacements);
            }

            $translations[$locale] = [
                'title' => $title,
                'message' => $message,
            ];
        }

        if (empty($translations)) {
            $fallbackLocale = config('app.fallback_locale', 'en');
            $translations[$fallbackLocale] = [
                'title' => $this->getSystemNotificationTitle($type, $replacements),
                'message' => $this->getSystemNotificationMessage($type, $replacements),
            ];
        }

        return $translations;
    }

    /**
     * Send notification to users by type key (all users of type or specific user IDs)
     */
    public function sendNotificationByUserType(
        string $userTypeKey,
        ?array $userIds,
        string $title,
        string $message,
        array $channels = ['database'],
        ?NotificationType $type = null,
        array $data = []
    ): array {
        // Get user type mappings from user input
        $userClass = NotificationUserType::getClass(intval($userTypeKey));
        $target = $this->determineNotificationTarget($userClass, $userIds);
        if (! $userClass || ! class_exists($userClass)) {
            throw new \InvalidArgumentException("Invalid user type: {$userTypeKey}");
        }

        // Merge notification type into data
        $notificationData = array_replace($data, [
            'type' => $type?->value ?? NotificationType::CUSTOM->value,
        ]);

        $translations = $data['translations'] ?? [];

        // If user_ids is null, send to all users of that type
        if (empty($userIds)) {
            // Get all users of the specified type
            $users = $userClass::all();

            if ($users->isEmpty()) {
                throw new \RuntimeException("No users found for user type: {$userTypeKey}");
            }

            // Send to all users
            $this->sendToUsers(
                $users->all(),
                $title,
                $message,
                $channels,
                $notificationData,
                $target,
                true // Use broadcast mode for better performance
            );

            return [
                'user_type' => $userTypeKey,
                'recipients_count' => $users->count(),
                'channels' => $channels,
                'title' => $title,
                'message' => $message,
                'translations' => $translations,
            ];
        } else {
            // Send to specific users
            $users = [];

            foreach ($userIds as $userId) {
                $user = $userClass::find($userId);
                if (! $user) {
                    throw new \RuntimeException("User not found: {$userId} for type {$userTypeKey}");
                }
                $users[] = $user;
            }

            // If only one user, use sendToUser, otherwise use sendToUsers
            if (count($users) === 1) {
                $this->sendToUser(
                    $users[0],
                    $title,
                    $message,
                    $channels,
                    $notificationData,
                    $target
                );
            } else {
                $this->sendToUsers(
                    $users,
                    $title,
                    $message,
                    $channels,
                    $notificationData,
                    $target,
                    true // Use broadcast mode for better performance
                );
            }

            return [
                'user_ids' => $userIds,
                'user_type' => $userTypeKey,
                'recipients_count' => count($users),
                'channels' => $channels,
                'title' => $title,
                'message' => $message,
                'translations' => $translations,
            ];
        }
    }

    /**
     * Determine notification target based on user type and user IDs
     */
    private function determineNotificationTarget(?string $userType, ?array $userIds): ?string
    {
        if ($userType === null) {
            return null;
        }

        // An empty array means "everyone of this type", same as null.
        $isBroadcastToAll = empty($userIds);

        $target = match ($userType) {
            User::class => $isBroadcastToAll
                ? NotificationTarget::ALL_CUSTOMERS
                : NotificationTarget::SPECIFIC_CUSTOMERS,
            TenantAdmin::class => $isBroadcastToAll
                ? NotificationTarget::ALL_TENANT_ADMINS
                : NotificationTarget::SPECIFIC_TENANT_ADMINS,
            Admin::class => $isBroadcastToAll
                ? NotificationTarget::ALL_ADMINS
                : NotificationTarget::SPECIFIC_ADMINS,
            VendorAdmin::class => $isBroadcastToAll
                ? NotificationTarget::ALL_VENDOR_ADMINS
                : NotificationTarget::SPECIFIC_VENDOR_ADMINS,
            default => null,
        };

        return $target !== null ? (string) $target->value : null;
    }

    /**
     * Resend a failed or pending notification
     *
     * @param  Notification  $notification  The notification to resend
     * @param  string|null  $locale  Optional locale for title/message (defaults to app locale)
     * @return array Response with notification details
     *
     * @throws \Exception If notification cannot be resent
     */
    /**
     * Resend by id, so the Admin controller never has to touch the model.
     *
     * @return array|null Null when no notification with that id exists.
     *
     * @throws \Exception When the notification exists but cannot be resent.
     */
    public function resendNotificationById(int $id, ?string $locale = null): ?array
    {
        $notification = $this->repository->getOneById($id);

        if (! $notification) {
            return null;
        }

        return $this->reSendNotification($notification, $locale);
    }

    public function reSendNotification(Notification $notification, ?string $locale = null): array
    {
        $queued = $this->delivery->retryNotification((int) $notification->id);
        if ($queued === 0) {
            throw new \DomainException('No eligible failed deliveries are available to retry.');
        }

        return ['notification_id' => (int) $notification->id, 'queued' => $queued, 'recipients_count' => $queued];
    }
}
