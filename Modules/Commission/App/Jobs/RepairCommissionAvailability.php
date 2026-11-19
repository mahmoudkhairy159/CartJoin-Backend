<?php

declare(strict_types=1);

namespace Modules\Commission\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Modules\Commission\App\Actions\CreateOrderItemCommissionAction;
use Modules\Commission\App\Contracts\CommissionAvailabilityInterface;
use Modules\Commission\App\Repositories\OrderItemCommissionRepository;
use Modules\Order\App\Models\OrderItem;
use Throwable;

final class RepairCommissionAvailability implements RunsWithoutTenancy, ShouldQueue
{
    use Queueable;

    public function __construct()
    {
        $this->onQueue('maintenance');
    }

    public function handle(
        CommissionAvailabilityInterface $availability,
        OrderItemCommissionRepository $commissions,
        CreateOrderItemCommissionAction $capture,
    ): void {
        foreach ($commissions->captureFailuresToRetry() as $failure) {
            $tenantId = (int) $failure->tenant_id;
            try {
                $item = OrderItem::where('tenant_id', $tenantId)->where('order_id', $failure->order_id)
                    ->with(['order', 'product'])->find($failure->order_item_id);
                if ($item !== null) {
                    $capture->execute($item);
                }
            } catch (Throwable $error) {
                report($error);
            } finally {
                // An unresolved line must eventually yield to later failures.
                $commissions->deferCaptureFailure($tenantId, (int) $failure->id);
            }
        }

        $availability->repair();
    }
}
