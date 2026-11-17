<?php

declare(strict_types=1);

namespace Modules\Payment\App\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Invoice\App\Models\Invoice;
use Modules\Notification\App\Contracts\NotificationServiceInterface;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Events\ManualCaptureRejected;
use Modules\User\App\Models\User;

/**
 * ENH-001 — a rejected bank-transfer proof leaves the payment in
 * awaiting_confirmation with no signal to the buyer that a new proof is
 * needed. This listener notifies the owning customer once, over the
 * database channel, with the rejection reason and no internal/proof data.
 *
 * 079-multi-vendor-checkout: a checkout-originated payment has no
 * `order_id` — the buyer is then resolved from the umbrella invoice's
 * `user_id`, the message references the invoice number, and the
 * notification data carries `invoice_id` (with `order_id` null).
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
        // older jobs / direct event construction without eager-loaded
        // order/invoice.
        $payment = $event->payment;
        $payment->loadMissing(['order', 'invoice']);

        $order = $payment->order;
        $invoice = $payment->invoice;

        $userId = null;
        $reference = null;

        if ($order instanceof Order) {
            $userId = $order->user_id;
            $reference = $order->order_number ?? (string) $order->id;
        } elseif ($invoice instanceof Invoice) {
            $userId = $invoice->user_id;
            $reference = $invoice->invoice_number ?? (string) $invoice->id;
        }

        if ($userId === null) {
            return;
        }

        $user = User::find($userId);

        if ($user === null) {
            return;
        }

        $messageKey = $order instanceof Order
            ? 'payment::app.notifications.proof-rejected-message'
            : 'payment::app.notifications.proof-rejected-invoice-message';

        $this->notifications->sendToUser(
            $user,
            trans('payment::app.notifications.proof-rejected-title'),
            trans($messageKey, [
                'order' => $reference,
                'invoice' => $reference,
                'reason' => $event->reason,
            ]),
            ['database'],
            [
                '_notification_tenant_id' => (int) $payment->tenant_id,
                'tenant_id' => (int) $payment->tenant_id,
                'payment_id' => (int) $payment->id,
                'order_id' => $order instanceof Order ? (int) $order->id : null,
                'invoice_id' => $invoice instanceof Invoice ? (int) $invoice->id : null,
            ],
        );
    }
}
