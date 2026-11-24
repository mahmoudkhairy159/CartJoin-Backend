<?php

declare(strict_types=1);

namespace Modules\Notification\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Log;
use Modules\Admin\App\Models\Admin;
use Modules\Notification\App\Contracts\NotificationServiceInterface;
use Modules\Notification\App\Contracts\SmsTransportInterface;
use Modules\Notification\App\Enums\NotificationTarget;
use Modules\Notification\App\Enums\NotificationTopic;
use Modules\Notification\App\Enums\NotificationType;
use Modules\Notification\App\Enums\NotificationUserType;
use Modules\Notification\App\Jobs\SendNotificationJob;
use Modules\Notification\App\Models\Notification;
use Modules\Notification\App\Models\NotificationSubscription;
use Modules\Notification\App\Models\NotificationTopic as ModelsNotificationTopic;
use Modules\Notification\App\Models\NotificationUser;
use Modules\Notification\App\Repositories\NotificationRepository;
use Modules\Notification\App\Services\Drivers\DatabaseDriver;
use Modules\Notification\App\Services\Drivers\EmailDriver;
use Modules\Notification\App\Services\Drivers\FcmDriver;
use Modules\Notification\App\Services\Drivers\SmsDriver;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\User\App\Models\User;
use Modules\VendorAdmin\App\Models\VendorAdmin;

class NotificationService implements NotificationServiceInterface
{
    protected NotificationRepository $repository;

    protected array $drivers;

    public function __construct(NotificationRepository $repository)
    {
        $this->repository = $repository;
        // Get drivers config - try multiple possible config keys
        $drivers = config('notification.drivers')
            ?? config('notification.config.drivers')
            ?? config('notification::config.drivers');

        // Fallback to default drivers if config is not found
        $defaultDrivers = [
            'database' => DatabaseDriver::class,
            'email' => EmailDriver::class,
            'sms' => SmsDriver::class,
            'fcm' => FcmDriver::class,
        ];

        // Ensure drivers is always an array
        $this->drivers = is_array($drivers) ? $drivers : $defaultDrivers;
    }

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
        if ($this->repository->isPrivateNotice($id)) {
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
        return ! $this->repository->isPrivateNotice($id) && (bool) $this->repository->deleteOne($id);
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

    /**
     * Active, subscribable topics for the tenant/user surfaces.
     *
     * @param  array{type?: string|null, search?: string|null}  $filters
     * @return array<int, array<string, mixed>>
     */
    public function getActiveTopics(array $filters = []): array
    {
        $query = ModelsNotificationTopic::query()->where('is_active', true);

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
        // Prepare translations if provided
        $translations = $data['translations'] ?? [];

        // If translations provided but title/message are empty, extract from translations
        if (! empty($translations) && empty($title) && empty($message)) {
            // Get user's preferred locale if user_id is provided
            $userLocale = null;
            if (! empty($data['user_id']) && ! empty($data['user_type'])) {
                $userClass = $data['user_type'];
                if (class_exists($userClass)) {
                    try {
                        $user = $userClass::find($data['user_id']);
                        if ($user && isset($user->preferable_language)) {
                            $userLocale = $user->preferable_language;
                        }
                    } catch (\Exception $e) {
                        // Continue with fallback
                    }
                }
            }

            // Fallback to app locale
            $locale = $userLocale ?? app()->getLocale() ?? config('app.locale', 'en');
            $fallbackLocale = config('app.fallback_locale', 'en');

            // Extract title and message from translations
            $title = $translations[$locale]['title']
                ?? $translations[$fallbackLocale]['title']
                ?? (reset($translations)['title'] ?? '');
            $message = $translations[$locale]['message']
                ?? $translations[$fallbackLocale]['message']
                ?? (reset($translations)['message'] ?? '');
        }

        // If translations not provided, use current locale with provided title/message
        if (empty($translations)) {
            $locale = app()->getLocale() ?? 'en';
            $translations[$locale] = [
                'title' => $title,
                'message' => $message,
            ];
        }

        if ($channel === 'sms' && app(SmsTransportInterface::class)->isTest()) {
            $data['delivery_mode'] = 'test_local_outbox';
        }

        // Set title and message in data
        if (! empty($title)) {
            $data['title'] = $title;
        }
        if (! empty($message)) {
            $data['message'] = $message;
        }

        // For FCM channel, if $to is an array, treat all tokens as a single recipient
        // For other channels, loop through each recipient
        if ($channel === 'fcm' && is_array($to)) {
            // FCM: All tokens should be sent together in one notification
            $notification = $this->repository->create([
                'tenant_id' => $data['_notification_tenant_id'] ?? app(TenantContextInterface::class)->id(),
                'topic_id' => $data['topic_id'] ?? null,
                'user_id' => $data['user_id'] ?? null,
                'user_type' => $data['user_type'] ?? null,
                'channel' => $channel,
                'type' => $data['type'] ?? 'custom',
                'title' => ! empty($data['title']) ? $data['title'] : (! empty($title) ? $title : null),
                'message' => ! empty($data['message']) ? $data['message'] : (! empty($message) ? $message : null),
                'data' => $data,
                'status' => 'pending',
                'translations' => $translations,
                'target' => $target,
            ]);

            // Dispatch job to queue with all tokens together
            SendNotificationJob::dispatch($channel, $to, $title, $message, array_merge($data, [
                'translations' => $translations,
            ]), $notification->id);
        } else {
            // For non-FCM channels, loop through recipients (email, sms, etc.)
            $recipients = is_array($to) ? $to : [$to];

            foreach ($recipients as $recipient) {
                // Create notification record first
                $notification = $this->repository->create([
                    'tenant_id' => $data['_notification_tenant_id'] ?? app(TenantContextInterface::class)->id(),
                    'topic_id' => $data['topic_id'] ?? null,
                    'user_id' => $data['user_id'] ?? null,
                    'user_type' => $data['user_type'] ?? null,
                    'channel' => $channel,
                    'type' => $data['type'] ?? 'custom',
                    'title' => ! empty($data['title']) ? $data['title'] : (! empty($title) ? $title : null),
                    'message' => ! empty($data['message']) ? $data['message'] : (! empty($message) ? $message : null),
                    'data' => $data,
                    'status' => 'pending',
                    'translations' => $translations,
                    'target' => $target,
                ]);

                // Dispatch job to queue - job will resolve title/message from translations based on user's language
                SendNotificationJob::dispatch($channel, $recipient, $title, $message, array_merge($data, [
                    'translations' => $translations,
                ]), $notification->id)->afterCommit();
            }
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
    public function sendToUser(Model $user, string $title, string $message, array $channels = ['database'], array $data = [], ?string $target = null)
    {
        // Get user's preferred locale
        $userLocale = $user->preferable_language ?? app()->getLocale() ?? 'en';

        // Prepare translations if not already provided
        $translations = $data['translations'] ?? [];
        if (empty($translations)) {
            // For now, save in user's preferred locale
            // You can extend this to save in multiple locales
            $translations[$userLocale] = [
                'title' => $title,
                'message' => $message,
            ];
        }

        foreach ($channels as $channel) {
            $to = match ($channel) {
                'sms' => $user->phone ?? null,
                'email' => $user->email ?? null,
                'fcm' => $this->getUserFcmTokens($user),
                'database' => (string) $user->id,
                default => null,
            };

            // Skip if no recipient (for FCM, check if array is not empty)
            if ($to === null || ($channel === 'fcm' && (is_array($to) && empty($to)))) {
                continue;
            }
            $this->send($channel, $to, $title, $message, array_replace($data, [
                'user_id' => $user->id,
                'user_type' => get_class($user),
                'translations' => $translations,
            ]), $target);
        }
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
        $userClass = config('notification.user_model', User::class);

        // Prepare user models
        $userModels = [];
        foreach ($users as $user) {
            if (is_numeric($user)) {
                $user = $userClass::find($user);
            }
            if ($user instanceof Model) {
                $userModels[] = $user;
            }
        }

        if (empty($userModels)) {
            return;
        }

        // Get user's preferred locale for translations
        $locale = app()->getLocale() ?? 'en';
        $translations = $data['translations'] ?? [];
        if (empty($translations)) {
            $translations[$locale] = [
                'title' => $title,
                'message' => $message,
            ];
        }

        // Add title and message to data based on first user's language preference
        if (! empty($translations) && ! empty($userModels)) {
            $firstUser = $userModels[0];
            $userLocale = $firstUser->preferable_language ?? app()->getLocale() ?? 'en';
            $fallbackLocale = config('app.fallback_locale', 'en');

            $localizedTitle = $translations[$userLocale]['title']
                ?? $translations[$fallbackLocale]['title']
                ?? (reset($translations)['title'] ?? $title);
            $localizedMessage = $translations[$userLocale]['message']
                ?? $translations[$fallbackLocale]['message']
                ?? (reset($translations)['message'] ?? $message);

            // Add to data
            $data['title'] = $localizedTitle;
            $data['message'] = $localizedMessage;
        } elseif (empty($translations)) {
            // If no translations, use the provided title/message
            $data['title'] = $title;
            $data['message'] = $message;
        }

        // Create single broadcast notification + all per-recipient pivot rows
        // inside ONE transaction, then dispatch jobs after commit.
        //
        // REQ-024-002: the parent-notification creation and EVERY pivot-row
        // write are wrapped in a single DB::transaction() so a mid-loop failure
        // rolls back the whole write phase (all-or-nothing, including the parent
        // notification). The per-recipient SendNotificationJob dispatches are
        // collected and run ONLY after the transaction commits — dispatching
        // inside an open transaction risks the queue worker seeing uncommitted
        // rows (especially under the `sync` queue driver used in tests).
        [$notification, $dispatches] = DB::transaction(function () use ($userModels, $channels, $data, $target, $translations) {
            $notification = $this->repository->create([
                'tenant_id' => $data['_notification_tenant_id'] ?? app(TenantContextInterface::class)->id(),
                'topic_id' => $data['topic_id'] ?? null,
                'user_id' => null, // No single user for broadcasts
                'user_type' => get_class($userModels[0]),
                'channel' => $channels[0] ?? 'database', // Default channel
                'type' => $data['type'] ?? 'custom',
                'target' => $target,
                'data' => $data,
                'status' => 'pending',
                'is_broadcast' => true,
                'recipients_count' => count($userModels),
                'translations' => $translations,
            ]);

            $pending = [];

            foreach ($userModels as $user) {
                foreach ($channels as $channel) {
                    $to = match ($channel) {
                        'sms' => $user->phone ?? null,
                        'email' => $user->email ?? null,
                        'fcm' => $this->getUserFcmTokens($user),
                        'database' => (string) $user->id,
                        default => null,
                    };

                    if ($to === null || ($channel === 'fcm' && (is_array($to) && empty($to)))) {
                        continue;
                    }

                    // Create pivot table entry (inside the transaction).
                    NotificationUser::create([
                        'system_notification_id' => $notification->id,
                        'user_id' => $user->id,
                        'user_type' => get_class($user),
                        'channel' => $channel,
                        'status' => 'pending',
                    ]);

                    // Stage the dispatch; it runs only after commit.
                    $pending[] = [
                        'channel' => $channel,
                        'to' => $to,
                        'data' => array_replace($data, [
                            'user_id' => $user->id,
                            'user_type' => get_class($user),
                            'notification_id' => $notification->id,
                            'is_broadcast' => true,
                        ]),
                    ];
                }
            }

            return [$notification, $pending];
        });

        // Dispatch one job per recipient/channel — strictly AFTER the write
        // transaction has committed, so workers only ever see committed rows.
        foreach ($dispatches as $dispatch) {
            SendNotificationJob::dispatch(
                $dispatch['channel'],
                $dispatch['to'],
                $title,
                $message,
                $dispatch['data'],
                $notification->id
            );
        }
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
    public function sendToTopic(string $topic, string $title, string $message, array $channels = ['fcm'], array $data = [])
    {
        $parsed = NotificationTopic::parse($topic);
        $topicType = $parsed['type'] ?? null;
        $identifier = $parsed['identifier'] ?? null;
        if ($topicType === 'tenant' && ctype_digit((string) $identifier) && (int) $identifier > 0) {
            $data['_notification_tenant_id'] = (int) $identifier;
        }

        $users = collect();

        // First, try to get topic from database (for custom topics or overrides)
        $topicModel = ModelsNotificationTopic::where('key', $topic)
            ->where('is_active', true)
            ->first();

        if ($topicModel && ! $topicModel->is_system) {
            // Custom topic - get subscribers from database
            $users = $this->getCustomTopicSubscribers($topic);
        } else {
            // System topic - use dynamic resolution
            match ($topicType) {
                NotificationTopic::TENANT->value => $users = $this->getTenantSubscribers((int) $identifier),
                NotificationTopic::ROLE->value => $users = $this->getRoleSubscribers($identifier),
                NotificationTopic::USER_TYPE->value => $users = $this->getUserTypeSubscribers((int) $identifier),
                NotificationTopic::ALL_USERS->value, NotificationTopic::SYSTEM->value => $users = $this->getAllSystemUsers(),
                default => $users = $this->getCustomTopicSubscribers($topic),
            };

            // If topic exists in DB, also include database subscribers (for hybrid approach)
            if ($topicModel) {
                $dbSubscribers = $this->getCustomTopicSubscribers($topic);
                $users = $users->merge($dbSubscribers)->unique('id');
            }
        }

        foreach ($users as $user) {
            // Get preferred channels from subscription if available
            $preferredChannels = $channels;
            if ($topicModel) {
                $subscription = NotificationSubscription::where('topic_id', $topicModel->id)
                    ->where('subscriber_id', $user->id)
                    ->where('subscriber_type', get_class($user))
                    ->where('is_active', true)
                    ->first();

                if ($subscription && $subscription->channels) {
                    $preferredChannels = $subscription->channels;
                }
            }

            // Prepare data with topic_id
            $notificationData = array_replace($data, [
                'topic_id' => $topicModel?->id,
            ]);

            $this->sendToUser($user, $title, $message, $preferredChannels, $notificationData);
        }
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
    public function broadcast(string $title, string $message, array $channels = ['fcm'], array $data = [])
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

    /**
     * Get subscribers for a tenant.
     */
    protected function getTenantSubscribers(int $tenantId): Collection
    {
        $userClass = config('notification.user_model', User::class);

        return $userClass::whereHas('tenantCustomers', fn ($q) => $q->where('tenant_customers.tenant_id', $tenantId)->where('tenant_customers.is_active', 1)->where('tenant_customers.blocked', 0))->get();
    }

    /**
     * Get subscribers for a role
     */
    protected function getRoleSubscribers(string $role): Collection
    {
        $userClass = config('notification.user_model', User::class);

        if (method_exists($userClass, 'role')) {
            return $userClass::role($role)->get();
        }

        return $userClass::whereHas('roles', fn ($q) => $q->where('name', $role))->get();
    }

    /**
     * Get subscribers for a user type
     */
    protected function getUserTypeSubscribers(int $userType): Collection
    {
        $userClass = config('notification.user_model', User::class);

        return $userClass::where('type', $userType)->get();
    }

    /**
     * Get all system users
     */
    protected function getAllSystemUsers(): Collection
    {
        $userClass = config('notification.user_model', User::class);

        return $userClass::all();
    }

    /**
     * Get subscribers for custom topic (from database subscriptions)
     */
    protected function getCustomTopicSubscribers(string $topic): Collection
    {
        $topicModel = ModelsNotificationTopic::where('key', $topic)
            ->where('is_active', true)
            ->first();

        if (! $topicModel) {
            return collect();
        }

        $subscriptions = $topicModel->activeSubscriptions()
            ->with('subscriber')
            ->get();

        return $subscriptions->map(function ($subscription) {
            return $subscription->subscriber;
        })->filter();
    }

    /**
     * Get system notification title (fallback)
     */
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

        $topic = ModelsNotificationTopic::where('key', $topicKey)->first();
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
        $topic = ModelsNotificationTopic::findOrCreateByKey($topicKey);

        NotificationSubscription::subscribe(
            $subscriber,
            $topic->id,
            $channels
        );
    }

    /**
     * Unsubscribe a user from a topic
     */
    public function unsubscribeFromTopic($subscriber, string $topicKey): void
    {
        $topic = ModelsNotificationTopic::where('key', $topicKey)->first();

        if ($topic) {
            NotificationSubscription::unsubscribe($subscriber, $topic->id);
        }
    }

    /**
     * Check if user is subscribed to a topic
     */
    public function isSubscribedToTopic($subscriber, string $topicKey): bool
    {
        $topic = ModelsNotificationTopic::where('key', $topicKey)->first();

        if (! $topic) {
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
            ->with('topic')
            ->get();

        return $subscriptions->map(function ($subscription) {
            return [
                'topic_key' => $subscription->topic->key,
                'topic_name' => $subscription->topic->name,
                'channels' => $subscription->channels,
                'subscribed_at' => $subscription->subscribed_at,
            ];
        })->toArray();
    }

    /**
     * Get all FCM tokens for a user (supports User, Admin, and TenantAdmin)
     *
     * @return array Array of FCM tokens
     */
    protected function getUserFcmTokens(Model $user): array
    {
        $userClass = get_class($user);

        // Determine which table/model to use based on user type
        try {
            // Check if user has routeNotificationForFcm method (Laravel Notifiable trait)
            // This is the preferred method as it uses the model's relationship
            if (method_exists($user, 'routeNotificationForFcm')) {
                $tokens = $user->routeNotificationForFcm();
                if (! empty($tokens)) {
                    return is_array($tokens) ? $tokens : [$tokens];
                }
            }

            // Fallback: Use direct model relationships based on user type
            if (method_exists($user, 'fcmTokens')) {
                $tokens = $user->fcmTokens()
                    ->where('is_active', true)
                    ->pluck('token')
                    ->filter()
                    ->toArray();

                if (! empty($tokens)) {
                    return $tokens;
                }
            }

            // Direct table access based on user type
            $tokens = $this->getFcmTokensFromTable($user, $userClass);
            if (! empty($tokens)) {
                return $tokens;
            }
        } catch (\Exception $e) {
            // Log error but continue with fallback
            Log::warning("Error getting FCM tokens for user: {$e->getMessage()}", [
                'user_id' => $user->id,
                'user_type' => $userClass,
            ]);
        }

        // Final fallback: Check for single fcm_token attribute
        if (isset($user->fcm_token) && ! empty($user->fcm_token)) {
            return [$user->fcm_token];
        }

        return [];
    }

    /**
     * Get FCM tokens directly from the appropriate table based on user type
     */
    protected function getFcmTokensFromTable(Model $user, string $userClass): array
    {
        $userId = $user->id;

        // Map user classes to their respective FCM token tables
        $tableMap = [
            User::class => 'fcm_tokens',
            Admin::class => 'admin_fcm_tokens',
            TenantAdmin::class => 'tenant_admin_fcm_tokens',
        ];

        // Find matching table
        $table = null;
        $foreignKey = null;

        foreach ($tableMap as $class => $tableName) {
            if ($userClass === $class || is_subclass_of($userClass, $class)) {
                $table = $tableName;
                // Determine foreign key column name
                switch ($tableName) {
                    case 'fcm_tokens':
                        $foreignKey = 'user_id';
                        break;
                    case 'admin_fcm_tokens':
                        $foreignKey = 'admin_id';
                        break;
                    case 'tenant_admin_fcm_tokens':
                        $foreignKey = 'tenant_admin_id';
                        break;
                }
                break;
            }
        }

        if ($table && $foreignKey) {
            try {
                // Actor-token tables are identity-owned rather than tenant-owned;
                // actor primary keys are global and the target is explicit.
                return DB::table($table)
                    ->where($foreignKey, $userId)
                    ->where('is_active', true)
                    ->pluck('token')
                    ->filter()
                    ->toArray();
            } catch (\Exception $e) {
                // Table might not exist yet or column might not exist
                Log::debug("Could not query FCM tokens from table: {$table}", [
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return [];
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
        // Only allow resending failed or pending notifications
        if (! in_array($notification->status, ['failed', 'pending'])) {
            throw new \Exception("Cannot resend notification with status: {$notification->status}. Only 'failed' or 'pending' notifications can be resent.");
        }

        // Determine locale
        $locale = $locale ?? app()->getLocale() ?? config('app.locale', 'en');
        $fallbackLocale = config('app.fallback_locale', 'en');

        // Get title and message from translations
        $title = $this->getNotificationTitle($notification, $locale, $fallbackLocale);
        $message = $this->getNotificationMessage($notification, $locale, $fallbackLocale);

        if (empty($title) || empty($message)) {
            throw new \Exception('Notification title or message is missing. Cannot resend notification.');
        }

        // Handle broadcast notifications
        if ($notification->is_broadcast) {
            return $this->resendBroadcastNotification($notification, $title, $message, $locale);
        }

        // Handle single-user notification
        return $this->resendSingleNotification($notification, $title, $message, $locale);
    }

    /**
     * Get notification title from translations
     */
    protected function getNotificationTitle(Notification $notification, string $locale, string $fallbackLocale): string
    {
        // Try to get from translations
        if (method_exists($notification, 'translate')) {
            $translation = $notification->translate($locale);
            if ($translation && ! empty($translation->title)) {
                return $translation->title;
            }

            // Try fallback locale
            $translation = $notification->translate($fallbackLocale);
            if ($translation && ! empty($translation->title)) {
                return $translation->title;
            }

            // Try any available translation
            $translations = $notification->translations;
            if ($translations && $translations->isNotEmpty()) {
                $firstTranslation = $translations->first();
                if ($firstTranslation && ! empty($firstTranslation->title)) {
                    return $firstTranslation->title;
                }
            }
        }

        // Fallback: try to get from data
        $data = $notification->data ?? [];
        if (isset($data['translations'][$locale]['title'])) {
            return $data['translations'][$locale]['title'];
        }
        if (isset($data['translations'][$fallbackLocale]['title'])) {
            return $data['translations'][$fallbackLocale]['title'];
        }

        // Last resort: use system notification title if type is set
        if (isset($data['type'])) {
            try {
                $type = NotificationType::from($data['type']);

                return $this->getSystemNotificationTitle($type, $data['replacements'] ?? []);
            } catch (\Exception $e) {
                // Type not found, continue
            }
        }

        return '';
    }

    /**
     * Get notification message from translations
     */
    protected function getNotificationMessage(Notification $notification, string $locale, string $fallbackLocale): string
    {
        // Try to get from translations
        if (method_exists($notification, 'translate')) {
            $translation = $notification->translate($locale);
            if ($translation && ! empty($translation->message)) {
                return $translation->message;
            }

            // Try fallback locale
            $translation = $notification->translate($fallbackLocale);
            if ($translation && ! empty($translation->message)) {
                return $translation->message;
            }

            // Try any available translation
            $translations = $notification->translations;
            if ($translations && $translations->isNotEmpty()) {
                $firstTranslation = $translations->first();
                if ($firstTranslation && ! empty($firstTranslation->message)) {
                    return $firstTranslation->message;
                }
            }
        }

        // Fallback: try to get from data
        $data = $notification->data ?? [];
        if (isset($data['translations'][$locale]['message'])) {
            return $data['translations'][$locale]['message'];
        }
        if (isset($data['translations'][$fallbackLocale]['message'])) {
            return $data['translations'][$fallbackLocale]['message'];
        }

        // Last resort: use system notification message if type is set
        if (isset($data['type'])) {
            try {
                $type = NotificationType::from($data['type']);

                return $this->getSystemNotificationMessage($type, $data['replacements'] ?? []);
            } catch (\Exception $e) {
                // Type not found, continue
            }
        }

        return '';
    }

    /**
     * Resend a single-user notification
     */
    protected function resendSingleNotification(Notification $notification, string $title, string $message, string $locale): array
    {
        // Get recipient information
        $to = $this->getNotificationRecipient($notification);

        if (empty($to)) {
            throw new \Exception('Cannot determine notification recipient. User information is missing.');
        }

        // Prepare notification data
        $data = $notification->data ?? [];
        $data['type'] = $notification->type ?? 'custom';
        $data['user_id'] = $notification->user_id;
        $data['user_type'] = $notification->user_type;
        $data['topic_id'] = $notification->topic_id;
        $data['resend_from_notification_id'] = $notification->id; // Track original notification

        // Get translations from notification
        $translations = $this->getNotificationTranslations($notification);

        // Reset notification status to pending
        $notification->update([
            'status' => 'pending',
            'sent_at' => null,
        ]);

        // Dispatch job directly with existing notification ID (don't create a new notification)
        SendNotificationJob::dispatch(
            $notification->channel,
            $to,
            $title,
            $message,
            array_merge($data, ['translations' => $translations]),
            $notification->id // Pass existing notification ID instead of creating new one
        );

        return [
            'notification_id' => $notification->id,
            'status' => 'pending',
            'channel' => $notification->channel,
            'resend_at' => now()->toIso8601String(),
        ];
    }

    /**
     * Resend a broadcast notification
     */
    protected function resendBroadcastNotification(Notification $notification, string $title, string $message, string $locale): array
    {
        // Get all failed or pending recipients
        $failedRecipients = $notification->users()
            ->whereIn('status', ['failed', 'pending'])
            ->get();

        if ($failedRecipients->isEmpty()) {
            throw new \Exception('No failed or pending recipients found for this broadcast notification.');
        }

        // Prepare notification data
        $data = $notification->data ?? [];
        $data['type'] = $notification->type ?? 'custom';
        $data['topic_id'] = $notification->topic_id;
        $data['resend_from_notification_id'] = $notification->id; // Track original notification

        // Get translations from notification
        $translations = $this->getNotificationTranslations($notification);

        // Reset notification status to pending
        $notification->update([
            'status' => 'pending',
            'sent_at' => null,
        ]);

        // Resend to each failed recipient
        $resendCount = 0;
        foreach ($failedRecipients as $notificationUser) {
            try {
                // Get the user model
                $userClass = $notificationUser->user_type;
                if (! class_exists($userClass)) {
                    Log::warning("User class not found for resend: {$userClass}", [
                        'notification_user_id' => $notificationUser->id,
                    ]);

                    continue;
                }

                $user = $userClass::find($notificationUser->user_id);
                if (! $user) {
                    Log::warning('User not found for resend', [
                        'notification_user_id' => $notificationUser->id,
                        'user_id' => $notificationUser->user_id,
                        'user_type' => $userClass,
                    ]);

                    continue;
                }

                // Get recipient address for the channel
                $to = match ($notificationUser->channel) {
                    'sms' => $user->phone ?? null,
                    'email' => $user->email ?? null,
                    'fcm' => $this->getUserFcmTokens($user),
                    'database' => (string) $user->id,
                    default => null,
                };

                if ($to === null || ($notificationUser->channel === 'fcm' && (is_array($to) && empty($to)))) {
                    Log::warning('No recipient address found for channel', [
                        'notification_user_id' => $notificationUser->id,
                        'channel' => $notificationUser->channel,
                    ]);

                    continue;
                }

                // Reset notification user status
                $notificationUser->update([
                    'status' => 'pending',
                    'sent_at' => null,
                ]);

                // Dispatch job to resend
                SendNotificationJob::dispatch(
                    $notificationUser->channel,
                    $to,
                    $title,
                    $message,
                    array_merge($data, [
                        'user_id' => $user->id,
                        'user_type' => get_class($user),
                        'notification_id' => $notification->id,
                        'is_broadcast' => true,
                        'notification_user_id' => $notificationUser->id,
                        'translations' => $translations,
                    ]),
                    $notification->id
                );

                $resendCount++;
            } catch (\Exception $e) {
                Log::error('Failed to resend notification to user', [
                    'notification_user_id' => $notificationUser->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return [
            'notification_id' => $notification->id,
            'status' => 'pending',
            'is_broadcast' => true,
            'recipients_resent' => $resendCount,
            'total_failed_recipients' => $failedRecipients->count(),
            'resend_at' => now()->toIso8601String(),
        ];
    }

    /**
     * Get recipient address for a notification
     */
    protected function getNotificationRecipient(Notification $notification): string|array|null
    {
        // If user relationship exists, get recipient from user
        if ($notification->user_id && $notification->user_type) {
            $userClass = $notification->user_type;
            if (class_exists($userClass)) {
                $user = $userClass::find($notification->user_id);
                if ($user) {
                    return match ($notification->channel) {
                        'sms' => $user->phone ?? null,
                        'email' => $user->email ?? null,
                        'fcm' => $this->getUserFcmTokens($user),
                        'database' => (string) $user->id,
                        default => null,
                    };
                }
            }
        }

        // Fallback: try to get from data
        $data = $notification->data ?? [];
        if (isset($data['to'])) {
            return $data['to'];
        }

        return null;
    }

    /**
     * Get all translations for a notification
     */
    protected function getNotificationTranslations(Notification $notification): array
    {
        $translations = [];

        // Get from translation relationship
        if (method_exists($notification, 'translations')) {
            $notification->load('translations');
            if ($notification->translations) {
                foreach ($notification->translations as $translation) {
                    $translations[$translation->locale] = [
                        'title' => $translation->title,
                        'message' => $translation->message,
                    ];
                }
            }
        }

        // Fallback: get from data
        if (empty($translations)) {
            $data = $notification->data ?? [];
            if (isset($data['translations']) && is_array($data['translations'])) {
                $translations = $data['translations'];
            }
        }

        return $translations;
    }
}
