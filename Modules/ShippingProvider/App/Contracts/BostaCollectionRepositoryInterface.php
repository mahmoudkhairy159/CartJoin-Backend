<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Contracts;

use Illuminate\Support\Collection;
use Modules\Order\App\Models\Order;
use stdClass;

interface BostaCollectionRepositoryInterface
{
    public function openBookings(int $tenantId, int $orderId): Collection;

    public function latestDelivery(int $tenantId, int $bookingId): ?stdClass;

    public function currencyCode(?int $currencyId): ?string;

    public function shipment(int $tenantId, int $shipmentId): ?stdClass;

    public function statementOrder(int $tenantId, int $orderId, bool $lock): ?Order;

    public function invoiceHasOtherOrders(Order $order): bool;
}
