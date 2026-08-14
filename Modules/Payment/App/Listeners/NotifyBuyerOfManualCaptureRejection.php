<?php

declare(strict_types=1);

namespace Modules\Payment\App\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Notification\App\Contracts\NotificationServiceInterface;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Events\ManualCaptureRejected;
use Modules\User\App\Models\User;

/**
 * ENH-001 — a rejected bank-transfer proof leaves the order in
 * awaiting_confirmation with no signal to the buyer that a new proof is
 * needed. This listener notifies the owning customer once, over the
 * database channel, with the rejection reason and no internal/proof data.
 */
final class NotifyBuyerOfManualCaptureRejection implements ShouldQueue
{
    use InteractsWithQueue;

    public int $tries = 3;

    public function __construct(
        private readonly NotificationServiceInterface $notifications,
    ) {}

    public function handle(ManualCaptureRejected $event): void
    {
        // Defence in depth for queued delivery: SerializesModels restores
        // only relations that were loaded at dispatch. loadMissing() covers
        // older jobs / direct event construction without an eager-loaded order.
        $event->payment->loadMissing('order');
        $order = $event->payment->order;

        if (! $order instanceof Order || $order->user_id === null) {
            return;
        }

        $user = User::find($order->user_id);

        if ($user === null) {
            return;
        }

        $this->notifications->sendToUser(
            $user,
            trans('payment::app.notifications.proof-rejected-title'),
            trans('payment::app.notifications.proof-rejected-message', [
                'order' => $order->order_number ?? (string) $order->id,
                'reason' => $event->reason,
            ]),
            ['database'],
            [
                'tenant_id' => (int) $event->payment->tenant_id,
                'payment_id' => (int) $event->payment->id,
                'order_id' => (int) $order->id,
            ],
        );
    }
}
