<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Repositories;

use Illuminate\Support\Collection;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Loyalty\App\Contracts\OrderRewardRepositoryInterface;
use Modules\Loyalty\App\Models\LoyaltyOrderReconciliation;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Enums\PaymentStatusCode;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderFulfillmentReceipt;
use Modules\Payment\App\Models\Payment;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Refund\App\Models\Refund;
use Modules\Tenant\App\Models\Tenant;

final class OrderRewardRepository extends CustomBaseRepository implements OrderRewardRepositoryInterface
{
    public function model(): string
    {
        return LoyaltyOrderReconciliation::class;
    }

    public function tenantForOrder(int $tenantId, int $orderId): Tenant
    {
        Order::where('tenant_id', $tenantId)->whereKey($orderId)->firstOrFail();

        return Tenant::withoutActiveScope()->whereKey($tenantId)->firstOrFail();
    }

    public function lockOrder(int $tenantId, int $orderId): Order
    {
        Tenant::withoutActiveScope()->whereKey($tenantId)->lockForUpdate()->firstOrFail();

        return Order::where('tenant_id', $tenantId)->whereKey($orderId)->lockForUpdate()->firstOrFail()
            ->load(['items' => fn ($q) => $q->where('tenant_id', $tenantId)->orderBy('id'), 'items.product.categories', 'user']);
    }

    public function work(int $tenantId, int $orderId): ?LoyaltyOrderReconciliation
    {
        return LoyaltyOrderReconciliation::where('tenant_id', $tenantId)->where('order_id', $orderId)->lockForUpdate()->first();
    }

    public function createWork(array $attributes): LoyaltyOrderReconciliation
    {
        return LoyaltyOrderReconciliation::create($attributes);
    }

    public function refunds(Order $order): Collection
    {
        return Refund::where('tenant_id', $order->tenant_id)->where('order_id', $order->id)
            ->where('status', RefundStatus::SUCCEEDED->value)->with(['items' => fn ($q) => $q->orderBy('id'), 'items.orderItem'])->orderBy('id')->get();
    }

    public function facts(Order $order, Collection $refunds, bool $testSeen): array
    {
        $deliveredHistory = $order->statusHistory()->where('tenant_id', $order->tenant_id)->where('to_status', 'delivered')->get();
        $receipt = OrderFulfillmentReceipt::where('tenant_id', $order->tenant_id)->where('order_id', $order->id)
            ->where('target_status', OrderStatusCode::DELIVERED->value)->first();
        $payment = Payment::where('tenant_id', $order->tenant_id)->whereIn('status', [PaymentStatusCode::PAID->value,
            PaymentStatusCode::PARTIAL_REFUND->value, PaymentStatusCode::REFUNDED->value])
            ->where(function ($q) use ($order): void {
                $q->where(fn ($legacy) => $legacy->where('order_id', $order->id)->whereNull('invoice_id'));
                if ($order->invoice_id !== null) {
                    $q->orWhere(fn ($invoice) => $invoice->where('invoice_id', $order->invoice_id)->whereNull('order_id'));
                }
            })->get(['metadata']);
        $test = $testSeen || (bool) $receipt?->is_test || $deliveredHistory->contains(fn ($h) => (bool) $h->is_test)
            || $payment->contains(fn ($captured) => ($captured->metadata['is_test'] ?? false) === true);
        $delivered = $order->status === OrderStatus::DELIVERED || $receipt !== null || $deliveredHistory->isNotEmpty();
        $snapshot = ['order' => [$order->id, $order->tenant_id, $order->user_id, $order->status->value,
            $order->payment_status->value, $order->settlement_completed_at, $order->settlement_review_at, (bool) $order->is_guest_checkout,
            $order->currency_id, (string) $order->grand_total, (string) $order->shipping_total, (string) $order->coupon_discount,
            $order->pricing_snapshot_version, (string) $order->subtotal, (string) $order->tax_total, (string) $order->loyalty_discount_total], 'test' => $test, 'delivered' => $delivered,
            'items' => $order->items->map(fn ($i) => [$i->id, $i->vendor_id, $i->quantity, (string) $i->line_total,
                (string) $i->unit_price, (string) $i->unit_discount, (string) $i->tax_amount])->all(),
            'refunds' => $refunds->map(fn ($r) => [$r->id, (string) $r->amount, $r->items->map(fn ($i) => [
                $i->id, $i->order_item_id, $i->quantity, (string) $i->amount, (string) $i->tax_amount])->all()])->all()];

        return ['hash' => hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR)), 'test' => $test, 'delivered' => $delivered];
    }

    public function attention(int $tenantId): Collection
    {
        return LoyaltyOrderReconciliation::where('tenant_id', $tenantId)->where('attempts', '>', 0)
            ->whereNotNull('last_error_class')->orderByDesc('attempts')->orderBy('id')->limit(50)->get();
    }

    public function candidates(int $tenantId, int $after): Collection
    {
        return Order::where('tenant_id', $tenantId)->where('id', '>', $after)->where(function ($q) use ($tenantId): void {
            $q->where('status', OrderStatusCode::DELIVERED->value)
                ->orWhereIn('id', LoyaltyOrderReconciliation::where('tenant_id', $tenantId)->select('order_id'))
                ->orWhereIn('id', Refund::where('tenant_id', $tenantId)->where('status', RefundStatus::SUCCEEDED->value)->select('order_id'))
                ->orWhereHas('statusHistory', fn ($h) => $h->where('tenant_id', $tenantId)->where('to_status', 'delivered'));
        })->orderBy('id')->limit(200)->get(['id']);
    }
}
