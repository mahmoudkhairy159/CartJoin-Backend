<?php

declare(strict_types=1);

namespace Modules\Invoice\Database\Seeders;

use Illuminate\Database\Seeder;
use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Invoice\App\Contracts\InvoiceServiceInterface;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Models\Order;
use Modules\Tenant\App\Models\Tenant;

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
        $context = app(TenantContextInterface::class);
        $tenants = Tenant::withoutGlobalScopes()->get()->keyBy('id');

        foreach ($groups as $orders) {
            /** @var Order $firstOrder */
            $firstOrder = $orders->first();
            $invoiceExists = Invoice::withoutGlobalScopes()
                ->where('tenant_id', $firstOrder->tenant_id)
                ->where('user_id', $firstOrder->user_id)
                ->where('idempotency_key', $firstOrder->idempotency_key)
                ->exists();

            // Issue inside the order's tenant context: the operations
            // placement service rejects invoice bindings when the resolved
            // context does not match the orders' tenant (HTTP requests get
            // this from middleware; seeders must emulate it).
            $tenant = $tenants->get($firstOrder->tenant_id);

            $invoice = $context->run(
                $tenant,
                Surface::CUSTOMER,
                Origin::STOREFRONT_ADDRESS,
                fn (): Invoice => $invoiceService->issueForOrders(
                    $orders->all(),
                    (int) $firstOrder->user_id,
                    (string) $firstOrder->idempotency_key,
                ),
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
