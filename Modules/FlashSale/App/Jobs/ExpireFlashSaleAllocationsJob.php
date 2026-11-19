<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\FlashSale\App\Contracts\FlashSaleAllocationInterface;
use Modules\Invoice\App\Contracts\InvoiceServiceInterface;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Exceptions\InvalidInvoiceTransitionException;
use Modules\Order\App\Contracts\OrderServiceInterface;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Services\FlashSalePaymentState;

final class ExpireFlashSaleAllocationsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TenantAwareJob;

    public int $tries = 3;

    public function __construct(public readonly int $tenantId) {}

    public function handle(
        FlashSaleAllocationInterface $allocations,
        InvoiceServiceInterface $invoices,
        FlashSalePaymentState $payments,
        OrderServiceInterface $orders,
    ): void {
        $cursor = 0;
        $at = now();
        $seen = [];
        while (($orderIds = $allocations->dueOrderIds($this->tenantId, $cursor, $at)) !== []) {
            foreach ($orderIds as $orderId) {
                $cursor = $orderId;
                try {
                    $processedInvoiceId = DB::transaction(function () use ($allocations, $invoices, $payments, $orders, $at, $orderId, $seen): ?int {
                        DB::table('tenants')->where('id', $this->tenantId)->lockForUpdate()->first();
                        if (! $allocations->hasExpiredHold($this->tenantId, [$orderId], $at)) {
                            return null;
                        }
                        $order = Order::query()->where('tenant_id', $this->tenantId)->find($orderId);
                        $invoice = $order?->invoice;
                        if ($invoice === null || isset($seen[$invoice->id])) {
                            return null;
                        }

                        $invoiceId = (int) $invoice->id;
                        if (! in_array($invoice->status->value, InvoiceStatus::cancellableValues(), true)
                            || $payments->hasCapture($this->tenantId, $invoiceId)) {
                            return $invoiceId;
                        }
                        if ($payments->isUnresolved($this->tenantId, $invoiceId)) {
                            if (Cache::add("flash-sale:expired-payment:{$this->tenantId}:{$invoice->id}", true, now()->addHour())) {
                                Log::warning('Expired flash sale allocation retained pending payment reconciliation.', [
                                    'tenant_id' => $this->tenantId, 'invoice_id' => $invoice->id,
                                ]);
                            }

                            return $invoiceId;
                        }

                        $reason = __('invoice::app.checkout.flash-payment-expired');
                        $payments->cancelUnfundedManualAttempts($this->tenantId, $invoiceId);
                        $children = $invoice->orders()->where('tenant_id', $this->tenantId)->orderBy('id')->get();
                        foreach ($children as $child) {
                            if ($orders->failOrder($child, $reason)->status !== OrderStatus::CANCELLED) {
                                throw new InvalidInvoiceTransitionException(__('invoice::app.errors.not-cancellable'));
                            }
                        }
                        $invoices->cancel($invoice, $reason);

                        return $invoiceId;
                    }, 3);
                    if ($processedInvoiceId !== null) {
                        $seen[$processedInvoiceId] = true;
                    }
                } catch (\Throwable $error) {
                    report($error);
                }
            }
        }
    }
}
