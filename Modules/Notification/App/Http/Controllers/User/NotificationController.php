<?php

declare(strict_types=1);

namespace Modules\Notification\App\Http\Controllers\User;

use Modules\Notification\App\Http\Controllers\BaseUserNotificationController;

class NotificationController extends BaseUserNotificationController
{
    protected function guard(): string
    {
        return 'user-api';
    }
}
