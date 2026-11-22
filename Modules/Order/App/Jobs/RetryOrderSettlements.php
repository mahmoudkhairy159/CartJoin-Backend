<?php

declare(strict_types=1);

namespace Modules\Order\App\Jobs;

use Modules\Order\App\Enums\PaymentStatusCode;
use Modules\Order\App\Enums\OrderStatusCode;
use App\Contracts\Tenancy\ServicesExistingTenantObligations;
use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Modules\Order\App\Contracts\OrderServiceInterface;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\PaymentStatus;
use Modules\Order\App\Models\Order;

final class RetryOrderSettlements implements ShouldQueue, ServicesExistingTenantObligations
{
    use Dispatchable, Queueable, TenantAwareJob;

    public function __construct(public readonly int $tenantId, public readonly ?int $orderId = null) {}

    public function handle(OrderServiceInterface $orders): void
    {
        Order::query()->where('tenant_id', $this->tenantId)
            ->when($this->orderId ?? null, fn ($query, $id) => $query->whereKey($id))
            ->where(fn ($query) => $query->whereNull('wallet_settlement_retry_at')->orWhere('wallet_settlement_retry_at', '<=', now()))
            ->whereNull('wallet_settlement_blocked_at')
            ->where(fn ($query) => $query->whereNull('gift_card_settlement_retry_at')->orWhere('gift_card_settlement_retry_at', '<=', now()))
            ->whereNull('gift_card_settlement_blocked_at')->whereNull('settlement_completed_at')
            ->where(function ($query): void {
                $query->whereNotNull('settlement_review_at')->orWhereNotNull('settlement_requested_at')
                    ->orWhere(function ($legacy): void {
                        $legacy->where('payment_status', PaymentStatusCode::PAID->value)
                            ->where('status', OrderStatusCode::PENDING->value)->where('wallet_total', '>', 0);
                    });
            })
            ->where(fn ($query) => $query->where('payment_status', PaymentStatusCode::PAID->value)
                ->orWhere(fn ($external) => $external->where('gift_card_total', '<=', 0)
                    ->where(fn ($wallet) => $wallet->where('wallet_total', '<=', 0)->orWhereNull('wallet_total'))))
            ->whereNotIn('status', [OrderStatusCode::CANCELLED->value, OrderStatusCode::REFUNDED->value])
            ->whereNotIn('payment_status', [PaymentStatusCode::REFUNDED->value, PaymentStatusCode::PARTIAL_REFUND->value])
            ->chunkById(50, function ($batch) use ($orders): void {
                foreach ($batch as $order) {
                    try {
                        $orders->confirmOrder($order, fromRecovery: true);
                    } catch (\Throwable $error) {
                        report($error);
                    }
                }
            });
    }
}
