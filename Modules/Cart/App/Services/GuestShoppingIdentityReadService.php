<?php

declare(strict_types=1);

namespace Modules\Cart\App\Services;

use Modules\Cart\App\Contracts\GuestShoppingIdentityReadInterface;
use Modules\Cart\App\Contracts\GuestShoppingRepositoryInterface;

final readonly class GuestShoppingIdentityReadService implements GuestShoppingIdentityReadInterface
{
    public function __construct(private GuestShoppingRepositoryInterface $repository) {}

    public function resolve(#[\SensitiveParameter] string $token, int $tenantId): ?array
    {
        if (strlen($token) !== 64 || ! ctype_xdigit($token) || $tenantId < 1) {
            return null;
        }
        $session = $this->repository->resolve($token, $tenantId);

        return $session ? ['session_id' => (int) $session->id, 'guest_user_id' => (int) $session->user_id, 'expires_at' => $session->expires_at->toIso8601String()] : null;
    }
}
