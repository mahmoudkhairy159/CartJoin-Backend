<?php

declare(strict_types=1);

namespace Modules\Cart\App\Contracts;

interface GuestShoppingIdentityReadInterface
{
    /** Validated existing tenant-bound capability only; never creates a guest or cart. */
    public function resolve(#[\SensitiveParameter] string $token, int $tenantId): ?array;
}
