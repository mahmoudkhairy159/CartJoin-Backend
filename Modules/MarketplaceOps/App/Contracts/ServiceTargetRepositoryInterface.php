<?php

declare(strict_types=1);

namespace Modules\MarketplaceOps\App\Contracts;

use Illuminate\Support\Collection;
use Modules\MarketplaceOps\App\Enums\OperationsActorType;
use Modules\MarketplaceOps\App\Models\OrderServiceTarget;

interface ServiceTargetRepositoryInterface
{
    public function lockOrder(int $tenantId, int $orderId): ?object;

    public function actorBelongsToOrder(OperationsActorType $type, int $actorId, object $order): bool;

    public function reconciliationBatch(int $afterId, int $limit = 200): Collection;

    public function target(int $tenantId, int $orderId): ?OrderServiceTarget;

    public function history(int $tenantId, int $orderId, array $statuses): ?object;

    public function physicalDispatch(int $tenantId, int $orderId): ?object;

    public function acceptedPolicy(int $tenantId, int $vendorId, string $confirmedAt): ?object;

    public function hadPolicy(int $tenantId, string $confirmedAt): bool;

    public function saveTarget(?OrderServiceTarget $target, array $attributes): OrderServiceTarget;
}
