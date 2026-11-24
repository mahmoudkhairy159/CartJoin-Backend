<?php

declare(strict_types=1);

namespace Modules\Notification\App\Contracts;

use Illuminate\Database\Eloquent\Model;

interface NotificationPushEndpointInterface
{
    public function unregister(Model $actor, string $token): void;
}
