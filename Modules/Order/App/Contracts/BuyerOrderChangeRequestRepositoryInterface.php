<?php

declare(strict_types=1);

namespace Modules\Order\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Order\App\Models\BuyerOrderChangeRequest;
use Modules\Order\App\Models\Order;

interface BuyerOrderChangeRequestRepositoryInterface
{
    public function ownedOrder(int $tenantId, int $buyerId, int $invoiceId, int $orderId): Order;

    public function buyerPage(int $tenantId, int $buyerId, int $page): LengthAwarePaginator;

    public function buyerOrderPage(int $tenantId, int $buyerId, int $invoiceId, int $orderId, int $page): LengthAwarePaginator;

    public function staffOrderPage(int $tenantId, int $orderId, int $page): LengthAwarePaginator;

    public function lockedForReview(int $tenantId, int $orderId, int $requestId): BuyerOrderChangeRequest;

    public function byKey(int $tenantId, int $buyerId, string $key): ?BuyerOrderChangeRequest;

    public function record(array $attributes): BuyerOrderChangeRequest;

    public function recordDecision(BuyerOrderChangeRequest $receipt, array $attributes): void;

    public function loadOutcomes(int $tenantId, iterable $requests): void;
}
