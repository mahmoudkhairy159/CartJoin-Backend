<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Contracts;

use Illuminate\Support\Collection;
use Modules\Shipping\App\Models\FulfillmentProjectionRequest;

interface FulfillmentProjectionRepositoryInterface
{
    public function lockOrder(int $tenantId, int $orderId): void;

    public function request(int $tenantId, int $orderId): FulfillmentProjectionRequest;

    public function lockedRequest(int $tenantId, int $orderId): ?FulfillmentProjectionRequest;

    public function save(FulfillmentProjectionRequest $request, array $attributes): void;

    public function due(int $tenantId, int $afterId, int $limit = 200): Collection;

    public function unrequestedSeals(int $tenantId, int $afterId, int $limit = 200): Collection;
}
