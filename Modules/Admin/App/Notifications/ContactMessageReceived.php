<?php

namespace Modules\Admin\App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\Core\App\Models\ContactMessage;

class ContactMessageReceived extends Notification implements ShouldQueue
{
    use Queueable;

    public $contactMessage;

    public function __construct(ContactMessage $contactMessage)
    {
        $this->contactMessage = $contactMessage;
    }

    public function via($notifiable)
    {
        return ['mail'];
    }

    public function toMail($notifiable)
    {
        return (new MailMessage)
            ->subject(__('New Contact Message Received'))
            ->markdown('vendor.mail.admin.contact_message_received', [
                'messageData' => $this->contactMessage,
                'admin' => $notifiable,
            ]);
    }
}
