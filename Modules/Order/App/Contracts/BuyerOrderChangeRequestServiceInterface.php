<?php

declare(strict_types=1);

namespace Modules\Order\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Order\App\Models\BuyerOrderChangeRequest;

interface BuyerOrderChangeRequestServiceInterface
{
    public function assertBuyerOrderVisible(int $buyerId, int $invoiceId, int $orderId): void;

    public function assertStaffOrderVisible(int $orderId): void;

    public function forBuyer(int $buyerId, int $page): LengthAwarePaginator;

    public function forBuyerOrder(int $buyerId, int $invoiceId, int $orderId, int $page): array;

    public function submit(int $buyerId, int $invoiceId, int $orderId, array $command): array;

    public function forStaffOrder(int $orderId, int $page): LengthAwarePaginator;

    public function review(int $orderId, int $requestId, int $actorId, array $command): BuyerOrderChangeRequest;
}
