<?php

declare(strict_types=1);

namespace Modules\Invoice\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Invoice\App\Contracts\InvoiceServiceInterface;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Models\Order;

/**
 * Replays CheckoutService's order-to-invoice stage: one umbrella invoice per
 * (tenant, buyer, idempotency key), with totals and lines transcribed from the
 * already-frozen child orders.
 */
class InvoiceSeeder extends Seeder
{
    use ReportsSeederStatistics;

    public function run(InvoiceServiceInterface $invoiceService): void
    {
        $groups = Order::withoutGlobalScopes()
            ->whereNotNull('idempotency_key')
            ->orderBy('tenant_id')
            ->orderBy('user_id')
            ->orderBy('id')
            ->get()
            ->groupBy(fn (Order $order): string => implode(':', [
                $order->tenant_id,
                $order->user_id,
                $order->idempotency_key,
            ]));

        $created = 0;
        $existing = 0;

        foreach ($groups as $orders) {
            /** @var Order $firstOrder */
            $firstOrder = $orders->first();
            $invoiceExists = Invoice::withoutGlobalScopes()
                ->where('tenant_id', $firstOrder->tenant_id)
                ->where('user_id', $firstOrder->user_id)
                ->where('idempotency_key', $firstOrder->idempotency_key)
                ->exists();

            $invoice = $invoiceService->issueForOrders(
                $orders->all(),
                (int) $firstOrder->user_id,
                (string) $firstOrder->idempotency_key,
            );

            if (! $invoiceExists) {
                $issuedAt = $orders->min('placed_at') ?? now();
                $invoice->timestamps = false;
                $invoice->forceFill([
                    'issued_at' => $issuedAt,
                    'created_at' => $issuedAt,
                    'updated_at' => $issuedAt,
                ])->saveQuietly();
                $invoice->timestamps = true;
                $created++;
            } else {
                $existing++;
            }
        }

        $this->seedStatistics('InvoiceSeeder', [
            'Checkout groups covered' => $groups->count(),
            'Invoices created' => $created,
            'Invoices already present' => $existing,
            'Invoices in database' => Invoice::withoutGlobalScopes()->count(),
        ]);
    }
}
