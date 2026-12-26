<?php

declare(strict_types=1);

namespace Modules\Notification\App\Contracts;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Modules\Notification\App\Models\NotificationPushEndpoint;

interface NotificationPushEndpointRepositoryInterface
{
    public function revoke(Model $actor, #[\SensitiveParameter] ?string $token = null, ?int $sessionId = null, ?string $staffSession = null): void;

    public function active(Model $actor, ?int $endpointId = null): Collection;

    public function withLockedEndpoint(Model $actor, NotificationPushEndpoint $endpoint, callable $send): mixed;

    public function recordOutcome(Model $actor, NotificationPushEndpoint $endpoint, bool $accepted): void;

    public function register(Model $actor, #[\SensitiveParameter] array $data, ?int $sessionId = null, ?string $staffSession = null): bool;

    public function staffSession(string $guard): ?string;
}
