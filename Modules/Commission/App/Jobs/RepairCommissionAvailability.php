<?php

declare(strict_types=1);

namespace Modules\Commission\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Modules\Commission\App\Actions\CreateOrderItemCommissionAction;
use Modules\Commission\App\Contracts\CommissionAvailabilityInterface;
use Modules\Commission\App\Contracts\OrderItemCommissionRepositoryInterface;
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
        OrderItemCommissionRepositoryInterface $commissions,
        CreateOrderItemCommissionAction $capture,
    ): void {
        foreach ($commissions->captureFailuresToRetry() as $failure) {
            $tenantId = (int) $failure->tenant_id;
            try {
                $item = $commissions->itemForCapture((int) $failure->order_item_id, $tenantId, (int) $failure->order_id);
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
