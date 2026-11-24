<?php

declare(strict_types=1);

namespace Modules\Notification\App\Services\Drivers;

use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Modules\Notification\App\Contracts\NotificationDriverInterface;
use Modules\Notification\App\Enums\NotificationDeliveryStatus as Status;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;

final class EmailDriver implements NotificationDriverInterface
{
    public function send(string|array $to, string $title, string $message, array $data = []): bool
    {
        return is_string($to) && $this->deliver($to, $title, $message, $data)[0] === Status::ACCEPTED;
    }

    /** @return array{Status, ?string, ?string} */
    public function deliver(#[\SensitiveParameter] string $to, string $title, string $message, array $data): array
    {
        if (filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
            return [Status::FAILED, 'invalid_email_address', null];
        }

        $unsubscribe = $data['list_unsubscribe'] ?? null;
        try {
            if (isset($data['action_url'])) {
                $message .= "\n\n".$data['action_url'];
            }
            if ($unsubscribe !== null) {
                $message .= "\n\n".__('notification::campaign.unsubscribe_title', [], $data['locale'] ?? null)."\n".$unsubscribe;
            }

            $sent = Mail::raw($message, function (Message $mail) use ($to, $title, $unsubscribe): void {
                $mail->to($to)->subject($title);
                if ($unsubscribe !== null) {
                    $headers = $mail->getSymfonyMessage()->getHeaders();
                    $headers->addTextHeader('List-Unsubscribe', '<'.$unsubscribe.'>');
                }
            });
        } catch (UnexpectedResponseException $error) {
            $code = (int) $error->getCode();
            if ($code >= 400 && $code < 500) {
                return [Status::RETRY, 'smtp_temporary_rejection', null];
            }
            if ($code >= 500 && $code < 600) {
                $reason = preg_match('/\b5\.1\.1\b/', $error->getMessage())
                    ? 'mailbox_does_not_exist'
                    : 'smtp_permanent_rejection';

                return [Status::FAILED, $reason, null];
            }

            throw $error;
        }

        if ($sent === null) {
            return [Status::FAILED, 'transport_rejected', null];
        }

        return [Status::ACCEPTED, null, substr($sent->getMessageId(), 0, 255)];
    }
}
