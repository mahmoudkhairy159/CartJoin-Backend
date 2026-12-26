<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Contracts;

use DateTimeInterface;
use Illuminate\Support\Collection;
use Modules\Cart\App\Models\Cart;
use Modules\Inventory\App\Models\InventoryLocation;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderAddress;
use Modules\Order\App\Models\OrderItem;
use Modules\Payment\App\Models\Payment;
use Modules\Vendor\App\Services\VendorFulfillment;

interface CheckoutOrderRepositoryInterface
{
    public function placementLines(Cart $cart): Collection;

    public function lockActiveVendors(array $vendorIds): Collection;

    public function vendorLocation(int $tenantId, int $vendorId, VendorFulfillment $fulfillment): ?InventoryLocation;

    public function orderCount(int $tenantId, DateTimeInterface $start, DateTimeInterface $end): int;

    public function placeOrder(int $tenantId, int $buyerId, array $attributes): Order;

    public function recordLine(Order $order, array $attributes): OrderItem;

    public function recordAddress(Order $order, array $attributes): OrderAddress;

    public function applyGiftCards(Order $order, string $amount, string $remaining): void;

    public function applyWallet(Order $order, string $amount, string $remaining): void;

    public function latestPayment(Invoice $invoice): ?Payment;
}
