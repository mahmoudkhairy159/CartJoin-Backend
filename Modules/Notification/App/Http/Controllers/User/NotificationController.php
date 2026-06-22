<?php

namespace Modules\Notification\App\Http\Controllers\Api;

use Modules\Notification\App\Http\Controllers\BaseUserNotificationController;

class NotificationController extends BaseUserNotificationController
{
    protected function guard(): string
    {
        return 'user-api';
    }
}


