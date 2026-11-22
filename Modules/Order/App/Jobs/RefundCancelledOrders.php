<?php

declare(strict_types=1);

namespace Modules\Order\App\Jobs;

use App\Contracts\Tenancy\ServicesExistingTenantObligations;
use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Models\Order;
use Modules\Refund\App\Contracts\RefundServiceInterface;

final class RefundCancelledOrders implements ShouldQueue, ServicesExistingTenantObligations
{
    use Dispatchable, Queueable, TenantAwareJob;

    public function __construct(public readonly int $tenantId, public readonly ?int $orderId = null)
    {
        $this->onQueue($orderId === null ? 'maintenance' : 'critical');
    }

    public function handle(RefundServiceInterface $refunds): void
    {
        Order::query()->where('tenant_id', $this->tenantId)
            ->where('status', OrderStatusCode::CANCELLED->value)
            ->where('cancellation_refund_retry_at', '<=', now())
            ->whereNull('cancellation_refund_allocated_at')
            ->when($this->orderId !== null, fn ($query) => $query->whereKey($this->orderId))
            ->orderBy('cancellation_refund_retry_at')->orderBy('id')->limit(50)->get()
            ->each(function (Order $order) use ($refunds): void {
                $pending = Order::query()->where('tenant_id', $this->tenantId)
                    ->whereKey($order->id)->whereNull('cancellation_refund_allocated_at');

                try {
                    $refunds->refundForCancellation($order);
                    $pending->update(['cancellation_refund_allocated_at' => now(), 'cancellation_refund_retry_at' => null]);
                } catch (\Throwable $error) {
                    $pending->update(['cancellation_refund_retry_at' => now()->addMinutes(15)]);
                    report($error);
                }
            });
    }
}
