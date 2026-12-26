<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Contracts;

interface SubscriptionCapacityPacksInterface
{
    public function offers(): array;

    public function dashboard(int $tenantId): array;

    public function create(array $data): array;

    public function update(int $tenantId, array $ids): array;
}
