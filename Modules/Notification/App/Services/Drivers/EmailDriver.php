<?php

declare(strict_types=1);

namespace Modules\Notification\App\Services\Drivers;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Modules\Notification\App\Contracts\NotificationDriverInterface;

class EmailDriver implements NotificationDriverInterface
{
    /**
     * Send notification via email
     *
     * @param  string|array  $to  Email address(es) - accepts string for compatibility
     * @param  string  $title  Email subject
     * @param  string  $message  Email body
     * @param  array  $data  Additional data including notification_id, user_id, etc.
     */
    public function send(string|array $to, string $title, string $message, array $data = []): bool
    {
        try {
            // Normalize to string (email channel uses single email address)
            $to = is_array($to) ? ($to[0] ?? '') : $to;

            // Validate email address
            if (empty($to) || ! filter_var($to, FILTER_VALIDATE_EMAIL)) {
                Log::warning('Invalid email address for notification', [
                    'to' => $to,
                    'notification_id' => $data['notification_id'] ?? null,
                ]);

                return false;
            }

            // You can create a dedicated Mailable class for notifications
            // For now, using a simple email
            Mail::raw($message, function ($mail) use ($to, $title, $data) {
                $mail->to($to)
                    ->subject($title);

                // Add reply-to if provided
                if (isset($data['reply_to'])) {
                    $mail->replyTo($data['reply_to']);
                }
            });

            Log::debug('Email notification sent', [
                'to' => $to,
                'notification_id' => $data['notification_id'] ?? null,
            ]);

            return true;
        } catch (\Exception $e) {
            Log::error("Email notification failed: {$e->getMessage()}", [
                'to' => $to,
                'notification_id' => $data['notification_id'] ?? null,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return false;
        }
    }
}
