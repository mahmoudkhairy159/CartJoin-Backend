<?php

declare(strict_types=1);

namespace Modules\Payment\App\Jobs;

use App\Contracts\Tenancy\ServicesExistingTenantObligations;
use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Reconciliation\CaseLedger;
use Modules\Payment\App\Reconciliation\ReconciliationKind;
use Modules\Refund\App\Contracts\RefundServiceInterface;

/**
 * BE-3 item 2: a success (capture) arrived for a payment whose orders or
 * invoice the decline retry window had already cancelled. The capture is
 * never resurrected into the orders; instead each cancelled order leg is
 * refunded to the original method through the refund service with a
 * deterministic idempotency key derived from the provider transaction id,
 * and the captured_after_cancellation reconciliation case is resolved.
 *
 * Dispatched DB::afterCommit from PaymentService::transitionToPaid.
 */
class RefundCapturedAfterCancellationJob implements ShouldQueue, ServicesExistingTenantObligations
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TenantAwareJob;

    public int $tries = 3;

    public int $timeout = 120;

    /**
     * @param  array<int, string>  $capturedLegs  order_id => captured external amount
     */
    public function __construct(
        public readonly int $tenantId,
        public readonly int $paymentId,
        public readonly array $capturedLegs,
        public readonly string $providerTransactionId,
    ) {
        $this->onQueue('default');
    }

    public function handle(RefundServiceInterface $refundService, CaseLedger $ledger): void
    {
        $payment = Payment::query()->where('tenant_id', $this->tenantId)->find($this->paymentId);
        if ($payment === null || ! in_array($payment->status, [PaymentStatus::PAID, PaymentStatus::PARTIAL_REFUND], true)) {
            return;
        }

        $orderId = null;
        try {
            foreach ($this->capturedLegs as $orderId => $amount) {
                $order = Order::query()->where('tenant_id', $this->tenantId)->find((int) $orderId);
                if ($order === null || $order->status->value !== 'cancelled') {
                    continue;
                }

                $lines = $order->items()->orderBy('id')->pluck('id')
                    ->map(static fn ($id): array => ['order_item_id' => (int) $id, 'quantity' => 0])->all();
                $balance = $lines === [] ? '0.00' : $refundService->refundableBalanceForLines($order, $lines)['total_balance'];
                $refundable = bccomp($balance, (string) $amount, 2) > 0 ? (string) $amount : $balance;
                if (bccomp($refundable, '0.00', 2) <= 0) {
                    continue;
                }

                $refundService->initiate(
                    $order,
                    $lines,
                    $refundable,
                    method: 'gateway',
                    reason: 'captured_after_cancellation',
                    idempotencyKey: $this->idempotencyKey((int) $orderId),
                    sourceType: 'captured_after_cancellation',
                    sourceId: (int) $payment->id,
                );
            }

            $ledger->resolve(
                'payment', $this->tenantId, ReconciliationKind::CAPTURED_AFTER_CANCELLATION->wireName(),
                'payment:'.$payment->id, 'capture_refunded_to_original_method',
            );
        } catch (\Throwable $error) {
            // The reconciliation case stays open for human review; the
            // job retries and the idempotency keys make replays safe.
            Log::warning('Captured-after-cancellation refund deferred.', [
                'tenant_id' => $this->tenantId,
                'payment_id' => $payment->id,
                'order_id' => $orderId,
                'error_type' => $error::class,
            ]);

            throw $error;
        }
    }

    /** Deterministic per order leg, derived from the provider transaction id. */
    private function idempotencyKey(int $orderId): string
    {
        return substr('capture-refund:'.$this->providerTransactionId.':'.$orderId, 0, 255);
    }
}
