<?php

declare(strict_types=1);

namespace Modules\User\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\User\App\Enums\CustomerSessionSurface;
use Modules\User\App\Models\CustomerSession;
use Modules\User\App\Models\User;

interface CustomerSessionRepositoryInterface
{
    public function start(User $user, CustomerSessionSurface $surface, int $expiryMinutes): string;

    public function active(User $user, string $identifier): bool;

    public function listForUser(User $user, ?string $identifier, int $page = 1): LengthAwarePaginator;

    public function findOwnedForUpdate(User $user, int $id): CustomerSession;

    public function revokeByIdentifier(User $user, string $identifier): void;

    public function lockByIdentifier(User $user, string $identifier): ?CustomerSession;

    public function revoke(User $user, CustomerSession $session): void;
}
