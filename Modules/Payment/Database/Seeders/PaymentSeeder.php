<?php

declare(strict_types=1);

namespace Modules\Payment\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Core\App\Services\ResponsiveImageService;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Core\Database\Seeders\Concerns\SeedsWithUtcTimestamps;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\PaymentStatus as OrderPaymentStatus;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\Payment\App\Models\Payment;

/** Seeds the one invoice-level payment attempt initiated after checkout. */
class PaymentSeeder extends Seeder
{
    use ReportsSeederStatistics;
    use SeedsWithUtcTimestamps;

    public function run(): void
    {
        $invoices = Invoice::withoutGlobalScopes()
            ->with(['orders' => fn ($query) => $query->withoutGlobalScopes()->orderBy('id')])
            ->orderBy('tenant_id')->orderBy('id')->get();

        if ($invoices->isEmpty()) {
            $this->command?->warn('PaymentSeeder: run OrderSeeder and InvoiceSeeder first.');

            return;
        }

        $created = 0;
        $updated = 0;
        $now = $this->seedNow();

        foreach ($invoices as $invoice) {
            $definition = $this->paymentDefinition(
                $invoice->orders,
                (int) $invoice->id,
            );
            if ($definition === null) {
                continue;
            }

            $payment = Payment::withoutGlobalScopes()
                ->where('invoice_id', $invoice->id)
                ->where('provider', $definition['provider'])
                ->first();
            $existed = $payment !== null;
            $payment ??= new Payment;
            $placedAt = $invoice->orders->min('placed_at') ?? $invoice->issued_at ?? $now;
            $paidAt = in_array($definition['status'], [PaymentStatus::PAID, PaymentStatus::REFUNDED, PaymentStatus::PARTIAL_REFUND], true)
                ? ($invoice->orders->min('paid_at') ?? $placedAt)
                : null;
            $refundedAt = in_array($definition['status'], [PaymentStatus::REFUNDED, PaymentStatus::PARTIAL_REFUND], true) ? $now : null;

            $proofPath = $definition['has_proof'] ? $this->storeDemoProof((int) $invoice->id) : null;

            DB::transaction(function () use ($payment, $invoice, $definition, $placedAt, $paidAt, $refundedAt, $now, $proofPath): void {
                $payment->timestamps = false;
                $payment->forceFill([
                    'tenant_id' => $invoice->tenant_id,
                    'order_id' => null,
                    'invoice_id' => $invoice->id,
                    'payment_intent_id' => null,
                    'provider' => $definition['provider'],
                    'provider_transaction_id' => $definition['provider_transaction_id'],
                    'amount' => $definition['amount'],
                    'currency_id' => $invoice->currency_id,
                    'status' => $definition['status'],
                    'paid_at' => $paidAt,
                    'refunded_amount' => $definition['refunded_amount'],
                    'refunded_at' => $refundedAt,
                    'proof_path' => $proofPath,
                    'metadata' => $definition['metadata'],
                    'confirmed_by_id' => null,
                    'confirmed_by_type' => null,
                    'created_at' => $placedAt,
                    'updated_at' => $now,
                ])->saveQuietly();
                $payment->timestamps = true;

                $invoiceStatus = match (true) {
                    in_array($invoice->status, [InvoiceStatus::CREDITED, InvoiceStatus::PARTIALLY_CREDITED, InvoiceStatus::CANCELLED], true) => $invoice->status,
                    $definition['status'] === PaymentStatus::FAILED
                        && $invoice->orders->every(fn (Order $order): bool => $order->status === OrderStatus::CANCELLED) => InvoiceStatus::CANCELLED,
                    in_array($definition['status'], [PaymentStatus::PAID, PaymentStatus::REFUNDED, PaymentStatus::PARTIAL_REFUND], true) => InvoiceStatus::PAID,
                    default => InvoiceStatus::ISSUED,
                };
                $invoice->timestamps = false;
                $invoice->forceFill([
                    'status' => $invoiceStatus,
                    'paid_at' => in_array($invoiceStatus, [InvoiceStatus::PAID, InvoiceStatus::CREDITED, InvoiceStatus::PARTIALLY_CREDITED], true)
                        ? ($invoice->paid_at ?? $paidAt)
                        : null,
                    'updated_at' => $now,
                ])->saveQuietly();
                $invoice->timestamps = true;
            });

            $existed ? $updated++ : $created++;
        }

        $this->seedStatistics('PaymentSeeder', [
            'Invoices covered' => $invoices->count(),
            'Payments created' => $created,
            'Payments updated' => $updated,
            'Payments in database' => Payment::withoutGlobalScopes()->count(),
        ]);
    }

    private function storeDemoProof(int $invoiceId): string
    {
        $path = "payments/proof/invoice-{$invoiceId}.png";
        $diskName = (string) config('payment.proof_disk', 'local');
        $disk = Storage::disk($diskName);

        if (! $disk->fileExists($path)) {
            $image = file_get_contents(__DIR__.'/fixtures/demo-proof.png');

            if ($image === false || ! $disk->put($path, $image)) {
                throw new \RuntimeException('Unable to store the demo payment proof.');
            }

            ResponsiveImageService::queue($diskName, $path, true);
        }

        return $path;
    }

    /**
     * @param  Collection<int, Order>  $orders
     * @return array{provider: PaymentGatewayProvider, provider_transaction_id: ?string, amount: string, status: PaymentStatus, refunded_amount: string, has_proof: bool, metadata: array<string, mixed>}|null
     */
    private function paymentDefinition(Collection $orders, int $invoiceId): ?array
    {
        if ($orders->isEmpty()) {
            return null;
        }

        $status = $this->aggregateStatus($orders);
        $amount = $orders->reduce(
            fn (string $total, Order $order): string => bcadd($total, (string) $order->external_payment_due, 2),
            '0.00',
        );
        $refunded = $orders->reduce(
            fn (string $total, Order $order): string => bcadd($total, (string) $order->refunded_total, 2),
            '0.00',
        );
        $transactionId = "SEED-TXN-INVOICE-{$invoiceId}";

        return match ($status) {
            OrderPaymentStatus::PAID => $this->definition(PaymentGatewayProvider::PAYMOB, $transactionId, $amount, PaymentStatus::PAID),
            OrderPaymentStatus::AWAITING_CONFIRMATION => $this->definition(PaymentGatewayProvider::BANK_TRANSFER, null, $amount, PaymentStatus::AWAITING_CONFIRMATION, true),
            OrderPaymentStatus::PENDING_APPROVAL => $this->definition(PaymentGatewayProvider::BANK_TRANSFER, null, $amount, PaymentStatus::PENDING_APPROVAL, true),
            OrderPaymentStatus::REFUNDED => $this->definition(PaymentGatewayProvider::PAYMOB, $transactionId, $amount, PaymentStatus::REFUNDED, false, $refunded),
            OrderPaymentStatus::PARTIAL_REFUND => $this->definition(PaymentGatewayProvider::PAYMOB, $transactionId, $amount, PaymentStatus::PARTIAL_REFUND, false, $refunded),
            OrderPaymentStatus::FAILED => $this->definition(PaymentGatewayProvider::PAYMOB, $transactionId, $amount, PaymentStatus::FAILED, false, '0.00', ['failure_reason' => 'provider_declined']),
            OrderPaymentStatus::PENDING => null,
        };
    }

    /** @param Collection<int, Order> $orders */
    private function aggregateStatus(Collection $orders): OrderPaymentStatus
    {
        $statuses = $orders->map(fn (Order $order): OrderPaymentStatus => $order->payment_status instanceof OrderPaymentStatus
            ? $order->payment_status
            : OrderPaymentStatus::from((string) $order->payment_status));

        foreach ([OrderPaymentStatus::REFUNDED, OrderPaymentStatus::PARTIAL_REFUND, OrderPaymentStatus::FAILED, OrderPaymentStatus::PENDING_APPROVAL, OrderPaymentStatus::AWAITING_CONFIRMATION, OrderPaymentStatus::PENDING] as $status) {
            if ($statuses->contains($status)) {
                return $status;
            }
        }

        return OrderPaymentStatus::PAID;
    }

    /**
     * @param  array<string, mixed>  $extraMetadata
     * @return array{provider: PaymentGatewayProvider, provider_transaction_id: ?string, amount: string, status: PaymentStatus, refunded_amount: string, has_proof: bool, metadata: array<string, mixed>}
     */
    private function definition(PaymentGatewayProvider $provider, ?string $transactionId, string $amount, PaymentStatus $status, bool $hasProof = false, string $refundedAmount = '0.00', array $extraMetadata = []): array
    {
        return [
            'provider' => $provider,
            'provider_transaction_id' => $transactionId,
            'amount' => $amount,
            'status' => $status,
            'refunded_amount' => $refundedAmount,
            'has_proof' => $hasProof,
            'metadata' => ['seeded' => true, ...$extraMetadata],
        ];
    }
}
