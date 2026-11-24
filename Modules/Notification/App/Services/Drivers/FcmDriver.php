<?php

declare(strict_types=1);

namespace Modules\Notification\App\Services\Drivers;

use Kreait\Firebase\Exception\Messaging\InvalidArgument;
use Kreait\Firebase\Exception\Messaging\InvalidMessage;
use Kreait\Firebase\Exception\Messaging\NotFound;
use Kreait\Firebase\Exception\Messaging\QuotaExceeded;
use Kreait\Firebase\Messaging\CloudMessage;
use Kreait\Firebase\Messaging\Notification;
use Kreait\Laravel\Firebase\Facades\Firebase;
use Modules\Notification\App\Contracts\NotificationDriverInterface;
use Modules\Notification\App\Enums\NotificationDeliveryStatus as Status;

final class FcmDriver implements NotificationDriverInterface
{
    public function send(string|array $to, string $title, string $message, array $data = []): bool
    {
        return is_string($to) && $this->deliver($to, $title, $message, $data)[0] === Status::ACCEPTED;
    }

    /** @return array{Status, ?string, ?string} */
    public function deliver(#[\SensitiveParameter] string $token, string $title, string $message, array $data): array
    {
        $payload = array_intersect_key($data, array_flip(['notification_id', 'action_url', 'store_id']));
        try {
            $result = Firebase::messaging()->send(CloudMessage::withTarget('token', $token)
                ->withNotification(Notification::create($title, $message))
                ->withData($payload));
        } catch (QuotaExceeded) {
            return [Status::RETRY, 'provider_quota', null];
        } catch (NotFound $error) {
            $details = data_get($error->errors(), 'error.details', []);
            $unregistered = collect($details)->contains(fn ($detail) => ($detail['errorCode'] ?? null) === 'UNREGISTERED');

            return [Status::FAILED, $unregistered ? 'unregistered_device' : 'provider_not_found', null];
        } catch (InvalidArgument|InvalidMessage) {
            return [Status::FAILED, 'invalid_provider_request', null];
        }

        $reference = $result['name'] ?? null;

        return [Status::ACCEPTED, null, is_string($reference) ? substr($reference, 0, 255) : null];
    }
}
