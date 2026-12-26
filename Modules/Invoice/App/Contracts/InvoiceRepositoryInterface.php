<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Modules\Invoice\App\Models\Invoice;
use Modules\Invoice\App\Models\InvoiceItem;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderAddress;
use Modules\Order\App\Models\OrderItem;

interface InvoiceRepositoryInterface
{
    public function list(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findById(int $id, int $tenantId): ?Invoice;

    public function detailForTenant(int $tenantId, int $invoiceId): ?Invoice;

    public function findGlobal(int $id): ?Invoice;

    public function listGlobal(array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function create(array $data): Invoice;

    public function findIssuedCheckout(int $tenantId, int $userId, string $idempotencyKey): ?Invoice;

    public function listForUser(int $userId, int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findOrderForBuyer(Invoice $invoice, int $orderId): ?Order;

    public function findForUser(int $userId, int $tenantId, int $invoiceId): ?Invoice;

    public function detailForUser(int $userId, int $tenantId, int $invoiceId): ?Invoice;

    public function listForVendor(int $vendorId, int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findForVendor(int $vendorId, int $tenantId, int $invoiceId): ?Invoice;

    public function lockTenant(int $tenantId): bool;

    public function lockDocument(Invoice $invoice): ?Invoice;

    public function lockUnassigned(int $tenantId, int $buyerId, int $currencyId, array $orderIds): Collection;

    public function attachOrder(Invoice $invoice, int $orderId): bool;

    public function transcribe(Invoice $invoice, OrderItem $item, array $attributes, array $locales): InvoiceItem;

    public function firstBillingOrder(Invoice $invoice): ?Order;

    public function billingAddress(Order $order): ?OrderAddress;

    public function withDocumentLines(Invoice $invoice): Invoice;

    public function markIssued(Invoice $invoice, array $attributes): Invoice;

    public function hasLiveOrders(Invoice $invoice): bool;

    public function markCancelled(Invoice $invoice, array $attributes): Invoice;

    public function capturedPaymentTotal(Invoice $invoice): string;

    public function creditedTotal(Invoice $invoice): string;

    public function recordAmounts(Invoice $invoice, array $attributes): Invoice;

    public function checkoutExists(int $tenantId, int $buyerId, string $key): bool;

    public function loadCheckout(Invoice $invoice): void;

    public function retainGuestProof(Invoice $invoice, string $fingerprint): void;
}
