<?php

namespace Modules\Notification\App\Services\Drivers;

use Illuminate\Support\Facades\Log;
use Modules\Notification\App\Contracts\NotificationDriverInterface;

class SmsDriver implements NotificationDriverInterface
{
    /**
     * Send notification via SMS
     * 
     * @param string|array $to Phone number(s) - accepts string for compatibility
     * @param string $title SMS title (usually not used in SMS, but kept for consistency)
     * @param string $message SMS message body
     * @param array $data Additional data including notification_id, user_id, etc.
     * @return bool
     */
    public function send(string|array $to, string $title, string $message, array $data = []): bool
    {
        try {
            // Normalize to string (SMS channel uses single phone number)
            $to = is_array($to) ? ($to[0] ?? '') : $to;
            
            // Validate phone number
            if (empty($to)) {
                Log::warning("Empty phone number for SMS notification", [
                    'notification_id' => $data['notification_id'] ?? null,
                ]);
                return false;
            }

            // TODO: Integrate with your SMS provider (e.g., Twilio, Nexmo, AWS SNS, etc.)
            // Example implementation with Twilio:
            // 
            // use Twilio\Rest\Client;
            // $client = new Client(config('services.twilio.sid'), config('services.twilio.token'));
            // $result = $client->messages->create(
            //     $to,
            //     [
            //         'from' => config('services.twilio.from'),
            //         'body' => $message
            //     ]
            // );
            // return $result->sid !== null;
            
            // Example with Nexmo/Vonage:
            // $nexmo = app('Nexmo\Client');
            // $message = $nexmo->message()->send([
            //     'to' => $to,
            //     'from' => config('services.nexmo.from'),
            //     'text' => $message
            // ]);
            // return $message['status'] === 0;
            
            // For now, just log it (remove this when implementing actual SMS)
            Log::info("SMS notification would be sent", [
                'to' => $to,
                'message' => $message,
                'notification_id' => $data['notification_id'] ?? null,
            ]);

            // Return true for now - implement actual SMS sending later
            // Change this to false when ready to enforce actual SMS sending
            return true;
        } catch (\Exception $e) {
            Log::error("SMS notification failed: {$e->getMessage()}", [
                'to' => $to,
                'notification_id' => $data['notification_id'] ?? null,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            return false;
        }
    }
}

