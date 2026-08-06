<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Notify a customer after their adjustment was posted (T108).
 * Dispatched after commit; never governs ledger success.
 */
final class WalletAdjustmentPostedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $direction,
        public readonly string $amount,
        public readonly string $currencyCode,
    ) {}

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $key = $this->direction === 'credit'
            ? 'wallet::app.notifications.adjustment-posted-credit-subject'
            : 'wallet::app.notifications.adjustment-posted-debit-subject';

        return (new MailMessage())
            ->subject(__($key, ['amount' => $this->amount]))
            ->line(__($key, ['amount' => $this->amount]));
    }
}
