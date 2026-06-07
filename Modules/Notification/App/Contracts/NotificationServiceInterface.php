<?php

namespace Modules\Notification\App\Contracts;

use Illuminate\Database\Eloquent\Model;
use Modules\Notification\App\Enums\NotificationType;
use Modules\Notification\App\Models\Notification;

interface NotificationServiceInterface
{
    public function send(string $channel, string|array $to, string $title, string $message, array $data = []): void;

    public function sendToUser(Model $user, string $title, string $message, array $channels = ['database'], array $data = []);

    public function sendToTopic(string $topic, string $title, string $message, array $channels = ['fcm'], array $data = []);

    public function sendToRole(string $role, string $title, string $message, array $channels = ['database'], array $data = []);

    public function broadcast(string $title, string $message, array $channels = ['fcm'], array $data = []);

    public function sendToUsers(array $users, string $title, string $message, array $channels = ['database'], array $data = []): void;

    public function sendToTenant(int $tenantId, string $title, string $message, array $channels = ['database'], array $data = []): void;

    public function sendToTripRiders(int $tripId, string $title, string $message, array $channels = ['database', 'fcm'], array $data = []): void;

    public function sendToTripDrivers(int $tripId, string $title, string $message, array $channels = ['database', 'fcm'], array $data = []): void;

    public function sendToUserType(int $userType, string $title, string $message, array $channels = ['database'], array $data = []): void;

    public function sendToAllSystemUsers(string $title, string $message, array $channels = ['database', 'fcm'], array $data = []): void;

    public function subscribeToTopic($subscriber, string $topicKey, ?array $channels = null): void;

    public function unsubscribeFromTopic($subscriber, string $topicKey): void;

    public function isSubscribedToTopic($subscriber, string $topicKey): bool;

    public function getUserSubscriptions($subscriber): array;

    public function sendSystemNotification(
        NotificationType $type,
        Model $user,
        array $replacements = [],
        array $channels = ['database'],
        array $data = [],
    ): void;

    public function sendCustomNotification(
        Model $user,
        string $title,
        string $message,
        array $channels = ['database'],
        array $data = []
    ): void;

    /**
     * Send notification to users by type key (all users of type or specific user IDs)
     *
     * @param  string  $userTypeKey  User type key (user, driver, admin, tenant_admin)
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
     * Resend a failed or pending notification
     *
     * @param  Notification  $notification  The notification to resend
     * @param  string|null  $locale  Optional locale for title/message (defaults to app locale)
     * @return array Response with notification details
     *
     * @throws \Exception If notification cannot be resent
     */
    public function reSendNotification(Notification $notification, ?string $locale = null): array;
}
