<?php

declare(strict_types=1);

namespace Modules\Cart\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface CartRecoveryInterface
{
    public function observeAction(int $tenantId, int $cartId, int $userId): void;

    public function scan(int $tenantId): void;

    public function deliver(int $tenantId, int $workId): void;

    public function retry(int $tenantId, int $workId, int $actorId, string $reason): void;

    public function listing(int $tenantId, int $perPage = 20): LengthAwarePaginator;
}
