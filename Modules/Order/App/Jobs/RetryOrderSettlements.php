<?php

declare(strict_types=1);

namespace Modules\Order\App\Jobs;

use Modules\Order\App\Enums\PaymentStatusCode;
use Modules\Order\App\Enums\OrderStatusCode;
use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Modules\Order\App\Contracts\OrderServiceInterface;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\PaymentStatus;
use Modules\Order\App\Models\Order;

final class RetryOrderSettlements implements ShouldQueue
{
    use Dispatchable, Queueable, TenantAwareJob;

    public function __construct(public readonly int $tenantId) {}

    public function handle(OrderServiceInterface $orders): void
    {
        Order::query()->where('tenant_id', $this->tenantId)
            ->whereNotNull('settlement_review_at')->whereNull('settlement_completed_at')
            ->whereNotIn('status', [OrderStatusCode::CANCELLED->value, OrderStatusCode::REFUNDED->value])
            ->whereNotIn('payment_status', [PaymentStatusCode::REFUNDED->value, PaymentStatusCode::PARTIAL_REFUND->value])
            ->chunkById(50, function ($batch) use ($orders): void {
                foreach ($batch as $order) {
                    try {
                        $orders->confirmOrder($order);
                    } catch (\Throwable $error) {
                        report($error);
                    }
                }
            });
    }
}
