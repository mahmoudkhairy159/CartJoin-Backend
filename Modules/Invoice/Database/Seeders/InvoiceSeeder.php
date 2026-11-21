<?php

declare(strict_types=1);

namespace Modules\Invoice\Database\Seeders;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Database\Seeder;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Invoice\App\Contracts\InvoiceServiceInterface;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Models\Order;
use Modules\Tenant\App\Models\Tenant;

/**
 * Replays the checkout → invoice lifecycle exactly as production runs it:
 *
 *  1. `issueForOrders()` creates the DRAFT umbrella invoice (numberless —
 *     a draft has no legal identity yet);
 *  2. `finalize()` allocates the gapless `invoice_number` through the
 *     sequence generator, stamps `issued_at`, freezes the billing/issuer
 *     snapshots, applies `invoice_settings.due_days` and moves the status
 *     to ISSUED (this is the only path to a numbered invoice — seeding it
 *     any other way leaves status≠DRAFT rows with NULL numbers, which the
 *     domain forbids);
 *  3. deterministic settlement states (PAID / PARTIALLY_PAID) are applied
 *     through the settlement columns the domain itself mutates
 *     (`amount_paid`, `amount_due`, `paid_at`, `status`) — never by
 *     touching the numbered/legal identity.
 *
 * Runs inside the order's tenant context: the operations placement service
 * rejects invoice bindings when the resolved context does not match the
 * orders' tenant (HTTP requests get this from middleware; seeders must
 * emulate it).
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
        $paid = 0;
        $partiallyPaid = 0;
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

            $tenant = $tenants->get($firstOrder->tenant_id);

            $invoice = $context->run(
                $tenant,
                Surface::CUSTOMER,
                Origin::STOREFRONT_ADDRESS,
                function () use ($invoiceService, $orders, $firstOrder): Invoice {
                    $draft = $invoiceService->issueForOrders(
                        $orders->all(),
                        (int) $firstOrder->user_id,
                        (string) $firstOrder->idempotency_key,
                    );

                    // The legal-identity stage: sequence number, issued_at,
                    // snapshots, due date — same call the settlement paths
                    // make in production.
                    return $invoiceService->finalize($draft);
                },
            );

            if ($invoiceExists) {
                $existing++;

                continue;
            }

            // Deterministic settlement mix across the created invoices:
            // every 3rd is fully paid, every 5th partially paid, the rest
            // stay ISSUED (awaiting payment). Only settlement columns are
            // written — the numbered identity stays untouched, matching the
            // domain guard's own allow-list.
            $created++;
            $ordinal = $created % 5;

            if ($ordinal === 0 || $ordinal === 3) {
                $paidAt = $orders->max('placed_at') ?? now();
                $invoice->timestamps = false;
                $invoice->forceFill([
                    'status' => InvoiceStatus::PAID,
                    'amount_paid' => $invoice->grand_total,
                    'amount_due' => '0.00',
                    'paid_at' => $paidAt,
                    'updated_at' => $paidAt,
                ])->saveQuietly();
                $invoice->timestamps = true;
                $paid++;
            } elseif ($ordinal === 2) {
                $partial = bcmul((string) $invoice->grand_total, '0.4', 2);
                $invoice->timestamps = false;
                $invoice->forceFill([
                    'status' => InvoiceStatus::PARTIALLY_PAID,
                    'amount_paid' => $partial,
                    'amount_due' => bcsub((string) $invoice->grand_total, $partial, 2),
                ])->saveQuietly();
                $invoice->timestamps = true;
                $partiallyPaid++;
            }
        }

        $this->seedStatistics('InvoiceSeeder', [
            'Checkout groups covered' => $groups->count(),
            'Invoices created' => $created,
            'Invoices already present' => $existing,
            'Invoices in database' => Invoice::withoutGlobalScopes()->count(),
            'Settled (PAID)' => $paid,
            'Settled (PARTIALLY_PAID)' => $partiallyPaid,
        ]);
    }
}
