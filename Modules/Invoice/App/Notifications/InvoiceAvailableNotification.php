<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\Invoice\App\Models\Invoice;

class InvoiceAvailableNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        protected readonly Invoice $invoice,
    ) {}

    public function via($notifiable): array
    {
        return $notifiable->email ? ['mail', 'database'] : ['database'];
    }

    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('invoice::app.notifications.invoice-available.subject', ['number' => $this->invoice->invoice_number]))
            ->line(__('invoice::app.notifications.invoice-available.line', ['number' => $this->invoice->invoice_number]));
    }

    public function toArray($notifiable): array
    {
        return [
            'invoice_id' => $this->invoice->id,
            'invoice_number' => $this->invoice->invoice_number,
        ];
    }
}
