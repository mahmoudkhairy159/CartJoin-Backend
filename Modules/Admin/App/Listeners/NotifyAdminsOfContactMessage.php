<?php

namespace Modules\Admin\App\Listeners;

use Illuminate\Support\Facades\Notification;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Notifications\ContactMessageReceived;
use Modules\Core\App\Events\ContactMessageCreated;

class NotifyAdminsOfContactMessage
{
    public function handle(ContactMessageCreated $event): void
    {
        $admins = Admin::get();

        Notification::send($admins, new ContactMessageReceived($event->message));
    }
}
