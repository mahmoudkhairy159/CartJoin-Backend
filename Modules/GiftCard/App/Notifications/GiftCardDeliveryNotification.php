<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Notifications;

use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;

final class GiftCardDeliveryNotification
{
    public function send(
        string $mailer, string $email, string $rawCode, string $amount, ?string $message, string $deliveryId,
    ): bool {
        $lines = [
            __('giftcard::delivery.ready', ['amount' => $amount]),
            $rawCode,
            __('giftcard::delivery.keep_private'),
        ];
        if (filled($message)) {
            $lines[] = $message;
        }

        return Mail::mailer($mailer)->raw(implode("\n\n", $lines), function (Message $mail) use ($email, $deliveryId): void {
            $mail->to($email)->subject(__('giftcard::app.delivery_subject'));
            $mail->getSymfonyMessage()->getHeaders()->addIdHeader('Message-ID', $deliveryId.'@giftcards.cartjoin');
        }) !== null;
    }
}
