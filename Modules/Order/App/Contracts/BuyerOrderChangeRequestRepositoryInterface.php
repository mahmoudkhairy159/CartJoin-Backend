<?php

declare(strict_types=1);

namespace Modules\Order\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Modules\Order\App\Models\BuyerOrderChangeRequest;
use Modules\Order\App\Models\Order;

interface BuyerOrderChangeRequestRepositoryInterface
{
    public function ownedOrder(int $tenantId, int $buyerId, int $invoiceId, int $orderId): Order;

    public function forOrder(int $tenantId, int $orderId): Builder;

    public function forBuyer(int $tenantId, int $buyerId): Builder;

    public function byKey(int $tenantId, int $buyerId, string $key): ?BuyerOrderChangeRequest;

    public function record(array $attributes): BuyerOrderChangeRequest;

    public function loadOutcomes(int $tenantId, iterable $requests): void;
}
