<?php

declare(strict_types=1);

namespace Modules\Notification\App\Services;

use Illuminate\Database\Eloquent\Model;
use Modules\Notification\App\Contracts\NotificationPushEndpointInterface;
use Modules\Notification\App\Contracts\NotificationPushEndpointRepositoryInterface;

final class NotificationPushEndpointService implements NotificationPushEndpointInterface
{
    public function __construct(private readonly NotificationPushEndpointRepositoryInterface $endpoints) {}

    public function unregister(Model $actor, #[\SensitiveParameter] string $token): void
    {
        $this->endpoints->revoke($actor, token: $token);
    }
}
