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
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Services\FlashSalePaymentState;

final class ExpireFlashSaleAllocationsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TenantAwareJob;

    public int $tries = 3;

    public function __construct(public readonly int $tenantId) {}

    public function handle(FlashSaleAllocationInterface $allocations, InvoiceServiceInterface $invoices, FlashSalePaymentState $payments): void
    {
        $cursor = 0;
        $at = now();
        $seen = [];
        while (($orderIds = $allocations->dueOrderIds($this->tenantId, $cursor, $at)) !== []) {
            foreach ($orderIds as $orderId) {
                $cursor = $orderId;
                try {
                    DB::transaction(function () use ($allocations, $invoices, $payments, $at, $orderId, &$seen): void {
                        DB::table('tenants')->where('id', $this->tenantId)->lockForUpdate()->first();
                        if (! $allocations->hasExpiredHold($this->tenantId, [$orderId], $at)) {
                            return;
                        }
                        $order = Order::query()->where('tenant_id', $this->tenantId)->find($orderId);
                        $invoice = $order?->invoice;
                        if ($invoice === null || isset($seen[$invoice->id])) {
                            return;
                        }

                        $seen[$invoice->id] = true;
                        if (! in_array($invoice->status->value, InvoiceStatus::cancellableValues(), true)
                            || $payments->hasCapture($this->tenantId, (int) $invoice->id)) {
                            return;
                        }
                        if ($payments->isUnresolved($this->tenantId, (int) $invoice->id)) {
                            if (Cache::add("flash-sale:expired-payment:{$this->tenantId}:{$invoice->id}", true, now()->addHour())) {
                                Log::warning('Expired flash sale allocation retained pending payment reconciliation.', [
                                    'tenant_id' => $this->tenantId, 'invoice_id' => $invoice->id,
                                ]);
                            }

                            return;
                        }

                        $invoices->cancel($invoice, __('invoice::app.checkout.flash-payment-expired'));
                    }, 3);
                } catch (\Throwable $error) {
                    report($error);
                }
            }
        }
    }
}
