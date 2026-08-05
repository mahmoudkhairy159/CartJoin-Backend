<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class GiftCardDeliveryNotification extends Notification
{
    use Queueable;

    public function __construct(private string $rawCode, private string $maskedCode, private string $amount) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject(__('giftcard::app.delivery_subject'))->line(__('giftcard::app.delivery_intro', ['amount' => $this->amount]))->line($this->rawCode)->line(__('giftcard::app.delivery_keep_safe', ['masked' => $this->maskedCode]));
    }
}
