<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Contracts;

interface CustomerSegmentPreviewInterface
{
    public function preview(int $tenantId, int $days, int $minimumOrders, ?string $minimumNetSpend): array;

    public function current(int $tenantId, int $groupId): ?array;

    public function publish(int $tenantId, int $groupId, array $criteria, \Illuminate\Database\Eloquent\Model $actor): array;

    public function refresh(int $tenantId, int $groupId): void;
}
