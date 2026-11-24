<?php

declare(strict_types=1);

namespace Modules\Notification\App\Listeners;

use Modules\Notification\App\Contracts\NotificationServiceInterface;
use Modules\Notification\App\Support\NotificationCopy;
use Modules\Order\App\Events\OrderCancelled;
use Modules\Order\App\Events\OrderConfirmed;
use Modules\Order\App\Events\OrderPlaced;
use Modules\Order\App\Models\Order;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Refund\App\Events\RefundSucceeded;
use Modules\TenantAdmin\App\Contracts\TenantAdminServiceInterface;
use Modules\User\App\Models\User;

final readonly class RecordOrderNotifications
{
    public function __construct(
        private NotificationServiceInterface $notifications,
        private TenantAdminServiceInterface $tenantAdmins,
    ) {}

    public function placed(OrderPlaced $event): void
    {
        $order = $event->order;
        $tenantId = (int) $order->tenant_id;
        $orderId = (int) $order->getKey();
        $invoiceId = (int) $order->invoice_id;

        $this->notifyBuyer(
            $order,
            $invoiceId > 0 ? 'checkout_placed' : 'order_placed',
            $invoiceId > 0 ? "checkout:{$invoiceId}:placed" : "order:{$orderId}:placed",
            ['database', 'email'],
        );

        $translations = NotificationCopy::commerce('order_placed_staff', ['number' => $order->order_number]);
        foreach ($this->tenantAdmins->notificationRecipients($tenantId, 'orders.show') as $admin) {
            $this->notifications->sendToUser($admin, '', '', ['database'], [
                '_notification_tenant_id' => $tenantId,
                '_notification_source_key' => "order:{$orderId}:placed_staff",
                'type' => 'order_placed',
                'order_id' => $orderId,
                'url' => '/orders/'.$orderId,
                'translations' => $translations,
            ]);
        }
    }

    public function confirmed(OrderConfirmed $event): void
    {
        $this->notifyBuyer($event->order, 'order_confirmed', "order:{$event->order->id}:confirmed", ['database', 'fcm']);
    }

    public function cancelled(OrderCancelled $event): void
    {
        $this->notifyBuyer($event->order, 'order_cancelled', "order:{$event->order->id}:cancelled", ['database', 'email']);
    }

    public function refunded(RefundSucceeded $event): void
    {
        $refund = $event->refund;
        if ($refund->status !== RefundStatus::SUCCEEDED) {
            return;
        }
        $order = $refund->order()->where('orders.tenant_id', $refund->tenant_id)->first();
        if ($order !== null) {
            $this->notifyBuyer($order, 'refund_succeeded', "refund:{$refund->id}:succeeded", ['database', 'email']);
        }
    }

    private function notifyBuyer(Order $order, string $type, string $sourceKey, array $channels): void
    {
        $buyer = $order->user;
        if (! $buyer instanceof User) {
            return;
        }

        $this->notifications->sendToUser($buyer, '', '', $channels, [
            '_notification_tenant_id' => (int) $order->tenant_id,
            '_notification_source_key' => $sourceKey,
            'type' => $type,
            'order_id' => (int) $order->getKey(),
            'url' => '/account/orders',
            'translations' => NotificationCopy::commerce($type, ['number' => $order->order_number]),
        ]);
    }
}
