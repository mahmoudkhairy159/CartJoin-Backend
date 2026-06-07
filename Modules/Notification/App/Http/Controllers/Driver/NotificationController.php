<?php

namespace Modules\Notification\App\Http\Controllers\Driver;

use Modules\Notification\App\Http\Controllers\BaseUserNotificationController;

class NotificationController extends BaseUserNotificationController
{
    protected function guard(): string
    {
        return 'driver-api';
    }
}


