<?php

declare(strict_types=1);

namespace Modules\Notification\App\Services\Drivers;

use Illuminate\Support\Facades\Log;
use Modules\Notification\App\Contracts\NotificationDriverInterface;
use Modules\Notification\App\Models\Notification;

class DatabaseDriver implements NotificationDriverInterface
{
    /**
     * Send notification to database (in-app notifications)
     *
     * @param  string|array  $to  User ID (for database channel) - accepts string for compatibility
     * @param  string  $title  Notification title
     * @param  string  $message  Notification message
     * @param  array  $data  Additional data including notification_id, user_id, user_type, type, etc.
     */
    public function send(string|array $to, string $title, string $message, array $data = []): bool
    {
        // Normalize to string (database channel uses user ID)
        $to = is_array($to) ? (string) ($to[0] ?? '') : (string) $to;

        try {
            // For database driver, the notification is already created in the service
            // We just need to update the status if notification ID is provided
            if (isset($data['notification_id'])) {
                $notification = Notification::find($data['notification_id']);

                if ($notification) {
                    $notification->update([
                        'status' => 'sent',
                        'sent_at' => now(),
                    ]);

                    Log::debug('Database notification sent', [
                        'notification_id' => $notification->id,
                        'user_id' => $notification->user_id,
                        'type' => $notification->type,
                    ]);
                } else {
                    Log::warning('Database notification not found', [
                        'notification_id' => $data['notification_id'],
                    ]);

                    return false;
                }
            } else {
                Log::warning('Database notification ID not provided in data');

                return false;
            }

            return true;
        } catch (\Exception $e) {
            Log::error("Database notification failed: {$e->getMessage()}", [
                'notification_id' => $data['notification_id'] ?? null,
                'to' => $to,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return false;
        }
    }
}
