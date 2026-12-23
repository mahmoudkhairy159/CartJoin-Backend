<?php

declare(strict_types=1);

namespace Modules\Payment\App\Jobs;

use App\Contracts\Tenancy\ServicesExistingTenantObligations;
use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Log;
use Modules\Invoice\App\Contracts\PaymentInitiatorInterface;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Events\OrderPlaced;
use Modules\Payment\App\Models\CheckoutPaymentOperation;

/** The normal request initiates synchronously. Only recover abandoned work here. */
final class ResumeCheckoutPayments implements ServicesExistingTenantObligations, ShouldQueue
{
    use Dispatchable, Queueable, TenantAwareJob;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(public readonly int $tenantId)
    {
        $this->onQueue('maintenance');
    }

    public function handle(PaymentInitiatorInterface $payments): void
    {
        $operations = CheckoutPaymentOperation::query()->where('tenant_id', $this->tenantId)
            ->where('created_at', '<=', now()->subMinutes(2))
            ->where(fn ($query) => $query->whereNull('notified_at')
                ->orWhere(fn ($pending) => $pending->whereNull('blocked_at')->whereNull('payment_intent_id')))
            ->orderBy('updated_at')->orderBy('id')->limit(50)->get();

        foreach ($operations as $operation) {
            $invoice = Invoice::query()->where('tenant_id', $this->tenantId)->find($operation->invoice_id);
            if (! $invoice) {
                $operation->update(['blocked_at' => now(), 'notified_at' => now()]);

                continue;
            }
            if ($operation->notified_at === null) {
                try {
                    foreach ($invoice->orders()->with('user')->where('tenant_id', $this->tenantId)->orderBy('id')->get() as $order) {
                        // Notification deliveries and webhooks each have a durable source key.
                        OrderPlaced::dispatch($order);
                    }
                    $operation->update(['notified_at' => now()]);
                } catch (\Throwable $error) {
                    $this->defer($operation, $error);
                }
            }
            if ($operation->pending()) {
                try {
                    // Invoice locking and the unique initial-intent link arbitrate
                    // duplicate jobs and a simultaneous foreground request.
                    $payments->initiate($invoice, $operation->method());
                } catch (\Throwable $error) {
                    $this->defer($operation, $error);
                }
            }
        }
    }

    private function defer(CheckoutPaymentOperation $operation, \Throwable $error): void
    {
        $operation->touch();
        Log::warning('Checkout dispatch deferred.', [
            'tenant_id' => $this->tenantId, 'operation_id' => $operation->id, 'exception' => $error::class,
        ]);
    }
}
