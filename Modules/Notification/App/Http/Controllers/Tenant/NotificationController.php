<?php

declare(strict_types=1);

namespace Modules\Notification\App\Http\Controllers\Tenant;

use Modules\Notification\App\Http\Controllers\BaseUserNotificationController;

class NotificationController extends BaseUserNotificationController
{
    protected function guard(): string
    {
        return 'tenant-api';
    }
}
