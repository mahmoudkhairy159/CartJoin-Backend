<?php

declare(strict_types=1);

namespace Modules\Refund\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\GiftCard\App\Models\OrderGiftCardRedemption;
use Modules\Order\App\Enums\PaymentStatusCode;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Payment\App\Enums\PaymentGatewayProviderCode;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Models\PaymentGateway;
use Modules\Refund\App\Contracts\RefundFundingRepositoryInterface;
use Modules\Refund\App\Enums\RefundFundingRail;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Refund\App\Models\Refund;
use Modules\Refund\App\Models\RefundItem;

final class RefundFundingRepository implements RefundFundingRepositoryInterface
{
    public function lockOrder(Order $order): Order
    {
        return Order::query()->where('tenant_id', $order->tenant_id)->lockForUpdate()->findOrFail($order->id);
    }

    public function orderFor(Refund $refund, bool $lock = false): ?Order
    {
        return $this->orderQuery($refund)->when($lock, fn ($query) => $query->lockForUpdate())->first();
    }

    public function requireOrder(Refund $refund): Order
    {
        return $this->orderQuery($refund)->firstOrFail();
    }

    private function orderQuery(Refund $refund): Builder
    {
        return Order::query()->where('tenant_id', $refund->tenant_id)->whereKey($refund->order_id)
            ->where('currency_id', $refund->currency_id);
    }

    public function itemIds(Order $order): Collection
    {
        return $this->itemsQuery($order)->orderBy('id')->pluck('id');
    }

    public function orderItems(Order $order, ?array $itemIds = null, bool $lock = false): Collection
    {
        return $this->itemsQuery($order)->when($itemIds !== null, fn ($query) => $query->whereKey($itemIds))
            ->when($lock, fn ($query) => $query->lockForUpdate())->get()->keyBy('id');
    }

    private function itemsQuery(Order $order): Builder
    {
        return OrderItem::query()->where('tenant_id', $order->tenant_id)->where('order_id', $order->id);
    }

    public function reservedLines(Order $order, array $orderItemIds, ?int $excludingCommandId = null): Collection
    {
        return RefundItem::query()->whereIn('order_item_id', $orderItemIds)
            ->whereHas('refund', fn (Builder $refund) => $refund->where('tenant_id', $order->tenant_id)
                ->where('order_id', $order->id)->holdsHeadroom()
                ->when($excludingCommandId !== null, fn ($query) => $query->where(fn ($scope) => $scope
                    ->whereNull('refund_command_id')->orWhere('refund_command_id', '!=', $excludingCommandId))))
            ->selectRaw('order_item_id, SUM(amount + tax_amount) AS gross, SUM(tax_amount) AS tax, SUM(quantity) AS qty')
            ->groupBy('order_item_id')->get()->keyBy('order_item_id');
    }

    public function reservedShipping(Order $order, ?RefundFundingRail $rail = null): string
    {
        return (string) $this->heldForOrder($order)
            ->when($rail !== null, fn ($query) => $query->where('funding_rail', $rail->value))
            ->sum('shipping_amount');
    }

    public function walletLineTotals(Order $order): Collection
    {
        $pending = $this->heldForOrder($order)->where('funding_rail', RefundFundingRail::WALLET->value);

        return RefundItem::query()->whereIn('refund_id', $pending->select('id'))
            ->selectRaw('order_item_id, SUM(amount + tax_amount) AS gross')->groupBy('order_item_id')->pluck('gross', 'order_item_id');
    }

    public function allocatedAmount(Payment $payment, int $orderId): ?string
    {
        $allocations = $payment->frozenOrderAllocations();
        if ($allocations === null) {
            return null; // Legacy capture without a frozen allocation map.
        }

        return (string) ($allocations->firstWhere('order_id', $orderId)?->external_amount ?? '0.00');
    }

    public function reservedByPayment(Payment $payment, int $orderId): string
    {
        return (string) Refund::query()->where('tenant_id', $payment->tenant_id)
            ->where('order_id', $orderId)->where('payment_id', $payment->id)->holdsHeadroom()->sum('amount');
    }

    public function reservedByRail(Order $order, RefundFundingRail $rail): string
    {
        return (string) $this->heldForOrder($order)->where('funding_rail', $rail->value)->sum('amount');
    }

    public function holdsLegacyRefund(Order $order): bool
    {
        return $this->heldForOrder($order)->whereNull('funding_rail')->exists();
    }

    private function heldForOrder(Order $order): Builder
    {
        return Refund::query()->where('tenant_id', $order->tenant_id)->where('order_id', $order->id)->holdsHeadroom();
    }

    public function capturedGiftCards(Order $order): string
    {
        return (string) OrderGiftCardRedemption::query()->where('tenant_id', $order->tenant_id)
            ->where('order_id', $order->id)->where('currency_id', $order->currency_id)->sum('amount_used');
    }

    public function hasSingleInvoiceOrder(Payment $payment): bool
    {
        return Order::query()->where('tenant_id', $payment->tenant_id)->where('invoice_id', $payment->invoice_id)->count() === 1;
    }

    // A checkout payment's invoice is authoritative. Legacy payments have only an order id.
    private function paymentsQuery(Order $order): Builder
    {
        return Payment::query()->where('tenant_id', $order->tenant_id)->where('currency_id', $order->currency_id)
            ->where(static function (Builder $query) use ($order): void {
                $query->where(fn ($owned) => $owned->whereNull('invoice_id')->where('order_id', $order->id));
                if ($order->invoice_id !== null) {
                    $query->orWhere('invoice_id', $order->invoice_id);
                }
            });
    }

    public function paymentsForAllocation(Order $order, bool $lock = false): Collection
    {
        return $this->paymentsQuery($order)
            ->whereIn('status', [PaymentStatusCode::PAID->value, PaymentStatusCode::PARTIAL_REFUND->value, PaymentStatusCode::REFUNDED->value])
            ->orderBy('id')->when($lock, fn ($query) => $query->lockForUpdate())->get();
    }

    public function paymentFor(Refund $refund, bool $lock = false): ?Payment
    {
        if ($refund->payment_id === null || ($order = $this->orderFor($refund)) === null) {
            return null;
        }

        return $this->paymentsQuery($order)->whereKey($refund->payment_id)
            ->when($lock, fn ($query) => $query->lockForUpdate())->first();
    }

    public function lockReplacementPayment(Order $order, int $paymentId): ?Payment
    {
        return $this->paymentsQuery($order)->whereKey($paymentId)
            ->whereIn('status', [PaymentStatusCode::PAID->value, PaymentStatusCode::PARTIAL_REFUND->value])
            ->lockForUpdate()->first();
    }

    public function gatewayFor(Payment $payment): ?PaymentGateway
    {
        return PaymentGateway::query()->where('tenant_id', $payment->tenant_id)
            ->where('provider', PaymentGatewayProviderCode::tryFromWire($payment->provider->value)?->value ?? 0)
            ->first();
    }

    public function paymentsForCache(Order $order): Collection
    {
        return $this->paymentsQuery($order)->get();
    }

    public function settledByPayment(Order $order, Collection $payments): Collection
    {
        // One grouped aggregate for the whole payment set instead of a query
        // per payment — syncCaches() runs on every transition. Deliberately
        // NOT filtered by order_id: sibling orders' refunds on a shared
        // invoice payment must count toward the same cache.
        return Refund::query()->where('tenant_id', $order->tenant_id)->where('currency_id', $order->currency_id)
            ->whereIn('payment_id', $payments->pluck('id'))
            ->where('status', RefundStatus::SUCCEEDED)
            ->get(['payment_id', 'amount'])
            ->groupBy('payment_id')
            ->map(static function ($rows): string {
                $total = '0.00';

                foreach ($rows as $row) {
                    $total = bcadd($total, (string) $row->amount, 2);
                }

                return $total;
            });
    }

    public function settledLines(Order $order): Collection
    {
        return RefundItem::whereHas('refund', fn ($refund) => $refund->where('tenant_id', $order->tenant_id)
            ->where('order_id', $order->id)->where('status', RefundStatus::SUCCEEDED))
            ->get(['order_item_id', 'amount', 'tax_amount', 'quantity']);
    }

    public function cachePayment(Order $order, Payment $payment, array $changes): void
    {
        $this->paymentsQuery($order)->whereKey($payment->id)->update($changes);
    }

    public function cacheLine(Order $order, OrderItem $item, string $amount, int $quantity): void
    {
        $this->itemsQuery($order)->whereKey($item->id)->update(['refunded_amount' => $amount, 'refunded_qty' => $quantity]);
    }

    public function cacheOrder(Order $order, array $changes): void
    {
        Order::query()->where('tenant_id', $order->tenant_id)->whereKey($order->id)->update($changes);
    }
}
