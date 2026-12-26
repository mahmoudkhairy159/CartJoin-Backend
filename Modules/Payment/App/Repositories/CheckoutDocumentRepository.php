<?php

declare(strict_types=1);

namespace Modules\Payment\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Currency\App\Models\Currency;
use Modules\Inventory\App\Enums\InventoryReservationStatus;
use Modules\Inventory\App\Models\InventoryReservation;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Enums\OrderAddressTypeCode;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Enums\PaymentStatusCode;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderAddress;
use Modules\Payment\App\Contracts\CheckoutDocumentRepositoryInterface;
use Modules\Payment\App\DTOs\OrderTenderTotals;
use Modules\Payment\App\Repositories\Queries\OrderPaymentQuery;

final class CheckoutDocumentRepository extends CustomBaseRepository implements CheckoutDocumentRepositoryInterface
{
    public function model(): string
    {
        return Invoice::class;
    }

    public function customerInvoice(int $tenantId, int $userId, int $invoiceId): Invoice
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId)->where('user_id', $userId)->findOrFail($invoiceId);
    }

    public function customerOrderInvoice(int $tenantId, int $userId, int $orderId): Invoice
    {
        $order = Order::query()->where('tenant_id', $tenantId)->where('user_id', $userId)->findOrFail($orderId);

        return $order->invoice()->where('tenant_id', $tenantId)->where('user_id', $userId)->firstOrFail();
    }

    public function lockCustomerInvoice(Invoice $invoice): Invoice
    {
        return $this->model->newQuery()->where('tenant_id', $invoice->tenant_id)
            ->where('user_id', $invoice->user_id)->lockForUpdate()->findOrFail($invoice->id);
    }

    public function invoice(int $tenantId, int $invoiceId, bool $lock = false): ?Invoice
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId)
            ->when($lock, fn ($query) => $query->lockForUpdate())->find($invoiceId);
    }

    public function invoiceExists(int $tenantId, int $invoiceId): bool
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId)->whereKey($invoiceId)->exists();
    }

    public function lockOrder(int $tenantId, int $orderId): ?Order
    {
        return Order::query()->where('tenant_id', $tenantId)->lockForUpdate()->find($orderId);
    }

    public function currencyCode(int $currencyId): ?string
    {
        return Currency::query()->whereKey($currencyId)->value('code');
    }

    private function liveOrders(Invoice $invoice): Builder
    {
        return Order::query()->where('invoice_id', $invoice->id)->where('tenant_id', $invoice->tenant_id)
            ->where('status', '!=', OrderStatusCode::CANCELLED->value);
    }

    public function hasLiveOrders(Invoice $invoice): bool
    {
        return $this->liveOrders($invoice)->exists();
    }

    public function includesGiftCard(Invoice $invoice): bool
    {
        return $invoice->orders()->where('tenant_id', $invoice->tenant_id)->where('is_gift_card_purchase', 1)->exists();
    }

    /** @return list<int> */
    public function liveOrderIds(Invoice $invoice): array
    {
        return $this->liveOrders($invoice)->pluck('id')->map(static fn ($id): int => (int) $id)->all();
    }

    /** @return Collection<int, Order> */
    public function openOrders(Invoice $invoice, bool $walletOnly = false): Collection
    {
        return $this->liveOrders($invoice)->when($walletOnly, fn ($query) => $query->where('wallet_total', '>', 0))
            ->orderBy('id')->get();
    }

    /** Read all four components together so a cancellation cannot split the financial snapshot. */
    public function liveTotals(Invoice $invoice): OrderTenderTotals
    {
        return OrderPaymentQuery::tenderTotals($this->liveOrders($invoice));
    }

    public function hasReleasedStock(Invoice $invoice, bool $lock = false): bool
    {
        return InventoryReservation::query()->where('tenant_id', $invoice->tenant_id)
            ->where('referenceable_type', (new Order)->getMorphClass())
            ->whereIn('referenceable_id', $this->liveOrderIds($invoice))
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->orderBy('id')->get(['status'])
            ->contains(fn (InventoryReservation $row) => $row->status === InventoryReservationStatus::RELEASED);
    }

    public function mirrorOrderStatus(int $tenantId, array $orderIds, PaymentStatusCode $status, array $extra): void
    {
        Order::query()->whereIn('id', $orderIds)->where('tenant_id', $tenantId)
            ->where('status', '!=', OrderStatusCode::CANCELLED->value)
            ->whereNotIn('payment_status', [
                PaymentStatusCode::PAID->value, PaymentStatusCode::PARTIAL_REFUND->value, PaymentStatusCode::REFUNDED->value,
            ])
            ->update(['payment_status' => $status->value] + $extra);
    }

    public function orderAddress(Order $order, OrderAddressTypeCode $type): ?OrderAddress
    {
        return $order->addresses()->where('tenant_id', $order->tenant_id)->where('type', $type->value)->first();
    }

    public function loadCheckoutDetails(Invoice $invoice): void
    {
        // A caller may have preloaded these relations in a central context.
        // Replace both collections before sending anything to the gateway.
        $invoice->load(['orders' => fn ($orders) => $orders->where('tenant_id', $invoice->tenant_id)
            ->with(['addresses' => fn ($addresses) => $addresses->where('tenant_id', $invoice->tenant_id)])]);
        $invoice->loadMissing('user');
    }

    public function isGuest(Invoice $invoice): bool
    {
        return $invoice->loadMissing('user')->user?->is_guest === true;
    }

    public function lockOrderOrFail(int $tenantId, int $orderId): Order
    {
        return Order::query()->where('tenant_id', $tenantId)->lockForUpdate()->findOrFail($orderId);
    }
}
