<?php

declare(strict_types=1);

namespace Modules\Payment\App\Contracts;

use Illuminate\Database\Eloquent\Collection;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Enums\OrderAddressTypeCode;
use Modules\Order\App\Enums\PaymentStatusCode;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderAddress;
use Modules\Payment\App\DTOs\OrderTenderTotals;

interface CheckoutDocumentRepositoryInterface
{
    public function customerInvoice(int $tenantId, int $userId, int $invoiceId): Invoice;

    public function customerOrderInvoice(int $tenantId, int $userId, int $orderId): Invoice;

    public function lockCustomerInvoice(Invoice $invoice): Invoice;

    public function invoice(int $tenantId, int $invoiceId, bool $lock = false): ?Invoice;

    public function invoiceExists(int $tenantId, int $invoiceId): bool;

    public function lockOrder(int $tenantId, int $orderId): ?Order;

    public function currencyCode(int $currencyId): ?string;

    public function hasLiveOrders(Invoice $invoice): bool;

    public function includesGiftCard(Invoice $invoice): bool;

    public function liveOrderIds(Invoice $invoice): array;

    public function openOrders(Invoice $invoice, bool $walletOnly = false): Collection;

    public function liveTotals(Invoice $invoice): OrderTenderTotals;

    public function hasReleasedStock(Invoice $invoice, bool $lock = false): bool;

    public function mirrorOrderStatus(int $tenantId, array $orderIds, PaymentStatusCode $status, array $extra): void;

    public function orderAddress(Order $order, OrderAddressTypeCode $type): ?OrderAddress;

    public function loadCheckoutDetails(Invoice $invoice): void;

    public function isGuest(Invoice $invoice): bool;

    public function lockOrderOrFail(int $tenantId, int $orderId): Order;
}
