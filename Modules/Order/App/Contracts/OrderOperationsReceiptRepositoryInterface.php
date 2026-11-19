<?php

declare(strict_types=1);

namespace Modules\Order\App\Contracts;

use Carbon\CarbonImmutable;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderStatusHistory;

interface OrderOperationsReceiptRepositoryInterface
{
    public function hasPlacement(int $tenantId, int $orderId): bool;

    public function bindInvoice(int $tenantId, array $orderIds, int $invoiceId, callable $ownsPlacement): void;

    public function retainPlacement(Order $order): void;

    public function retainHistory(OrderStatusHistory $history, bool $system, bool $checkedNoHandoff): void;

    public function confirmation(int $tenantId, int $orderId, CarbonImmutable $confirmedAt): ?array;

    public function confirmationCoverage(?int $tenantId, ?int $vendorId, CarbonImmutable $asOf): array;
}
