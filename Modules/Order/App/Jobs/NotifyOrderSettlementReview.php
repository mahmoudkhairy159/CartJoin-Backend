<?php

declare(strict_types=1);

namespace Modules\Order\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Modules\Notification\App\Contracts\NotificationServiceInterface;
use Modules\Order\App\Models\Order;
use Modules\TenantAdmin\App\Contracts\TenantAdminServiceInterface;

final class NotifyOrderSettlementReview implements ShouldQueue
{
    use Dispatchable, Queueable, TenantAwareJob;

    public function __construct(public readonly int $tenantId, public readonly int $orderId) {}

    public function handle(TenantAdminServiceInterface $admins, NotificationServiceInterface $notifications): void
    {
        $order = Order::query()->where('tenant_id', $this->tenantId)->whereNotNull('settlement_review_at')->find($this->orderId);
        if (! $order) {
            return;
        }

        foreach ($admins->notificationRecipients($this->tenantId, 'orders.show') as $admin) {
            $notifications->sendToUser($admin, __('order::app.review-notice-title'),
                __('order::app.review-notice-message', ['number' => $order->order_number]), ['database'],
                ['_notification_tenant_id' => $this->tenantId, 'order_id' => $this->orderId]);
        }
    }
}
