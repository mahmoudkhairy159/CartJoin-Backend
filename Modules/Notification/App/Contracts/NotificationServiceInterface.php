<?php

declare(strict_types=1);

namespace Modules\Notification\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Modules\Notification\App\Enums\NotificationType;
use Modules\Notification\App\Models\Notification;
use Modules\User\App\Models\User;

interface NotificationServiceInterface
{
    /*
    |--------------------------------------------------------------------------
    | Read / management surface (consumed by the controllers)
    |--------------------------------------------------------------------------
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
    ): LengthAwarePaginator;

    public function getNotification(int $id, array $with = []): ?Notification;

    /**
     * Update a notification and optionally replace its translations, atomically.
     *
     * @param  array<string, array{title?: string, message?: string}>  $translations
     * @return Notification|null Null when the update failed.
     */
    public function updateNotification(int $id, array $attributes, array $translations = [], array $with = []): ?Notification;

    public function deleteNotification(int $id): bool;

    /**
     * @return Notification|null Null when the notification does not exist.
     */
    public function markNotificationAsRead(int $id, array $with = []): ?Notification;

    /**
     * @return array{total:int,sent:int,pending:int,failed:int,read:int,unread:int}
     */
    public function getStatistics(): array;

    public function getDeliverySummary(int $notificationId): array;

    /**
     * Recipient-scoped inbox listing.
     */
    public function getInbox(int|string $userId, ?string $userType = null, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    /**
     * Recipient-scoped read. Null when missing OR not owned by this recipient.
     */
    public function findInboxNotification(int $id, int|string $userId, ?string $userType = null): ?Notification;

    public function markInboxNotificationAsRead(int $id, int|string $userId, ?string $userType = null): bool;

    public function markInboxAsRead(int|string $userId, ?string $userType = null): int;

    public function getInboxUnreadCount(int|string $userId, ?string $userType = null): int;

    public function dismissInboxNotification(int $id, int|string $userId, ?string $userType = null): bool;

    public function storeBillingInbox(int $tenantId, int $recipientId, array $translations, string $locale): void;

    public function storeOrderDraftInbox(int $tenantId, User $recipient, array $translations, string $locale, string $url): void;

    public function storeSupportTicketInbox(?int $tenantId, string $recipientType, int $recipientId, int $ticketId, string $event, array $translations): void;

    public function storeFlashSaleInbox(int $tenantId, Model $recipient, int $campaignId, array $translations, string $url): void;

    public function storeFeatureReleaseInbox(int $tenantId, int $recipientId, int $noticeId, array $translations): void;

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getActiveTopics(array $filters = []): array;

    /*
    |--------------------------------------------------------------------------
    | Send surface
    |--------------------------------------------------------------------------
    */

    public function send(string $channel, string|array $to, string $title, string $message, array $data = [], ?string $target = null): void;

    public function sendToUser(Model $user, string $title, string $message, array $channels = ['database'], array $data = [], ?string $target = null);

    public function sendToUsers(array $users, string $title, string $message, array $channels = ['database'], array $data = [], ?string $target = null, bool $useBroadcast = false): void;

    public function sendToTopic(string $topic, string $title, string $message, array $channels = ['database'], array $data = []);

    public function sendToRole(string $role, string $title, string $message, array $channels = ['database'], array $data = []);

    public function broadcast(string $title, string $message, array $channels = ['database'], array $data = []);

    public function sendToTenant(int $tenantId, string $title, string $message, array $channels = ['database'], array $data = [], ?string $target = null): void;

    public function sendToUserType(int $userType, string $title, string $message, array $channels = ['database'], array $data = []): void;

    public function sendToAllSystemUsers(string $title, string $message, array $channels = ['database', 'fcm'], array $data = []): void;

    public function sendSystemNotification(
        NotificationType $type,
        Model $user,
        array $replacements = [],
        array $channels = ['database'],
        array $data = [],
        ?string $target = null,
    ): void;

    public function sendCustomNotification(
        Model $user,
        string $title,
        string $message,
        array $channels = ['database'],
        array $data = [],
        ?string $target = null
    ): void;

    /**
     * Send notification to users by type key (all users of type or specific user IDs)
     *
     * @param  string  $userTypeKey  User type key (customer/user, admin, tenant_admin)
     * @param  array|null  $userIds  Array of user IDs to send to, or null to send to all users of that type
     * @param  string  $title  Notification title
     * @param  string  $message  Notification message
     * @param  array  $channels  Notification channels (database, email, sms, fcm)
     * @param  NotificationType|null  $type  Notification type enum
     * @param  array  $data  Additional notification data
     * @return array Result array with recipients_count and other info
     *
     * @throws \InvalidArgumentException If user type is invalid
     * @throws \RuntimeException If no users found
     */
    public function sendNotificationByUserType(
        string $userTypeKey,
        ?array $userIds,
        string $title,
        string $message,
        array $channels = ['database'],
        ?NotificationType $type = null,
        array $data = []
    ): array;

    /**
     * Resend a failed or pending notification by id.
     *
     * @return array|null Null when no notification with that id exists.
     *
     * @throws \Exception If the notification exists but cannot be resent.
     */
    public function resendNotificationById(int $id, ?string $locale = null): ?array;

    /**
     * Resend a failed or pending notification.
     *
     * @throws \Exception If notification cannot be resent
     */
    public function reSendNotification(Notification $notification, ?string $locale = null): array;

    /*
    |--------------------------------------------------------------------------
    | Topic subscriptions
    |--------------------------------------------------------------------------
    */

    /**
     * Subscribe a recipient to a topic and report the resulting state.
     *
     * @return array{topic_key: string, channels: array|null, was_already_subscribed: bool}
     */
    public function subscribe($subscriber, string $topicKey, ?array $channels = null): array;

    /**
     * Unsubscribe a recipient from a topic and report the prior state.
     *
     * @return array{topic_key: string, was_subscribed: bool}
     */
    public function unsubscribe($subscriber, string $topicKey): array;

    public function subscribeToTopic($subscriber, string $topicKey, ?array $channels = null): void;

    public function unsubscribeFromTopic($subscriber, string $topicKey): void;

    public function isSubscribedToTopic($subscriber, string $topicKey): bool;

    public function getUserSubscriptions($subscriber): array;
}
