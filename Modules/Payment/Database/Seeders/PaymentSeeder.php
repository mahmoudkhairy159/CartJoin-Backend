<?php

declare(strict_types=1);

namespace Modules\Payment\Database\Seeders;

use Carbon\CarbonInterface;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Core\Database\Seeders\Concerns\SeedsWithUtcTimestamps;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Order\App\Enums\PaymentStatus as OrderPaymentStatus;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Models\PaymentGateway;

/**
 * Seeds deterministic payment transactions and tenant payment gateways on top
 * of the OrderSeeder's snapshots, mirroring each order's payment_status so the
 * admin Payments list reconciles with the Orders list.
 *
 * Idempotent by (tenant_id, order_id, provider, provider_transaction_id /
 * system_credit marker). Requires OrderSeeder (and therefore Tenant, User,
 * Product, Currency, Coupon seeders) to have run first.
 */
class PaymentSeeder extends Seeder
{
    use ReportsSeederStatistics;
    use SeedsWithUtcTimestamps;

    public function run(): void
    {
        $orders = Order::withoutGlobalScopes()
            ->orderBy('tenant_id')
            ->orderBy('id')
            ->get(['id', 'tenant_id', 'user_id', 'order_number', 'payment_status', 'grand_total', 'currency_id', 'paid_at', 'placed_at']);

        if ($orders->isEmpty()) {
            $this->command?->warn('PaymentSeeder: no seeded orders found; run OrderSeeder first.');

            return;
        }

        $created = 0;
        $updated = 0;
        $gatewaysSeeded = 0;
        $now = $this->seedNow();

        foreach ($orders as $order) {
            $definition = $this->paymentDefinition($order);

            if ($definition === null) {
                continue;
            }

            $payment = Payment::withoutGlobalScopes()
                ->where('order_id', $order->id)
                ->where('provider', $definition['provider'])
                ->first();
            $existed = $payment !== null;
            $payment ??= new Payment;

            $paidAt = in_array($definition['status'], [PaymentStatus::PAID, PaymentStatus::REFUNDED, PaymentStatus::PARTIAL_REFUND], true)
                ? ($order->paid_at ?? $now)
                : null;
            $refundedAt = $paidAt !== null && in_array($definition['status'], [PaymentStatus::REFUNDED, PaymentStatus::PARTIAL_REFUND], true)
                ? $now
                : null;

            DB::transaction(function () use ($payment, $order, $definition, $paidAt, $refundedAt, $now): void {
                $payment->timestamps = false;
                $payment->forceFill([
                    'tenant_id' => $order->tenant_id,
                    'order_id' => $order->id,
                    'payment_intent_id' => null,
                    'provider' => $definition['provider'],
                    'provider_transaction_id' => $definition['provider_transaction_id'],
                    'amount' => $definition['amount'],
                    'currency_id' => $order->currency_id,
                    'status' => $definition['status'],
                    'paid_at' => $paidAt,
                    'refunded_amount' => $definition['refunded_amount'],
                    'refunded_at' => $refundedAt,
                    'proof_path' => $definition['has_proof'] ? "payments/proof/seed-{$order->id}.png" : null,
                    'metadata' => $definition['metadata'],
                    'confirmed_by_id' => null,
                    'confirmed_by_type' => null,
                    'created_at' => $order->placed_at ?? $now,
                    'updated_at' => $now,
                ])->saveQuietly();
                $payment->timestamps = true;
            });

            $existed ? $updated++ : $created++;
        }

        $gatewaysSeeded = $this->seedGateways($now);

        $this->seedStatistics('PaymentSeeder', [
            'Tenants covered' => $orders->unique('tenant_id')->count(),
            'Payments created' => $created,
            'Payments updated' => $updated,
            'Gateways seeded' => $gatewaysSeeded,
            'Payments in database' => Payment::withoutGlobalScopes()->count(),
        ]);
    }

    /**
     * Maps one seeded order to its deterministic payment row. Orders that are
     * still pre-payment (pending with nothing submitted) stay payment-less —
     * exactly the lifecycle the real flow produces.
     *
     * @return array{provider: PaymentGatewayProvider, provider_transaction_id: ?string, amount: string, status: PaymentStatus, refunded_amount: string, has_proof: bool, metadata: ?array}|null
     */
    private function paymentDefinition(Order $order): ?array
    {
        $orderStatus = OrderPaymentStatus::from($order->payment_status instanceof OrderPaymentStatus
            ? $order->payment_status->value
            : (string) $order->payment_status);

        $transactionId = sprintf('SEED-TXN-%s', str_replace('-', '', (string) $order->order_number));

        return match ($orderStatus) {
            // Customer completed an online payment -> settled.
            OrderPaymentStatus::PAID => [
                'provider' => PaymentGatewayProvider::PAYMOB,
                'provider_transaction_id' => $transactionId,
                'amount' => (string) $order->grand_total,
                'status' => PaymentStatus::PAID,
                'refunded_amount' => '0.00',
                'has_proof' => false,
                'metadata' => ['channel' => 'online', 'seeded' => true],
            ],
            // Transfer submitted, admin review pending.
            OrderPaymentStatus::AWAITING_CONFIRMATION => [
                'provider' => PaymentGatewayProvider::BANK_TRANSFER,
                'provider_transaction_id' => null,
                'amount' => (string) $order->grand_total,
                'status' => PaymentStatus::AWAITING_CONFIRMATION,
                'refunded_amount' => '0.00',
                'has_proof' => true,
                'metadata' => ['channel' => 'manual', 'seeded' => true],
            ],
            // Proof queued for approval.
            OrderPaymentStatus::PENDING_APPROVAL => [
                'provider' => PaymentGatewayProvider::BANK_TRANSFER,
                'provider_transaction_id' => null,
                'amount' => (string) $order->grand_total,
                'status' => PaymentStatus::PENDING_APPROVAL,
                'refunded_amount' => '0.00',
                'has_proof' => true,
                'metadata' => ['channel' => 'manual', 'seeded' => true],
            ],
            // Settled then fully returned.
            OrderPaymentStatus::REFUNDED => [
                'provider' => PaymentGatewayProvider::PAYMOB,
                'provider_transaction_id' => $transactionId,
                'amount' => (string) $order->grand_total,
                'status' => PaymentStatus::REFUNDED,
                'refunded_amount' => (string) $order->grand_total,
                'has_proof' => false,
                'metadata' => ['channel' => 'online', 'seeded' => true],
            ],
            // Settled then partially returned.
            OrderPaymentStatus::PARTIAL_REFUND => [
                'provider' => PaymentGatewayProvider::PAYMOB,
                'provider_transaction_id' => $transactionId,
                'amount' => (string) $order->grand_total,
                'status' => PaymentStatus::PARTIAL_REFUND,
                'refunded_amount' => '25.00',
                'has_proof' => false,
                'metadata' => ['channel' => 'online', 'seeded' => true],
            ],
            // Collection failed with the provider.
            OrderPaymentStatus::FAILED => [
                'provider' => PaymentGatewayProvider::PAYMOB,
                'provider_transaction_id' => $transactionId,
                'amount' => (string) $order->grand_total,
                'status' => PaymentStatus::FAILED,
                'refunded_amount' => '0.00',
                'has_proof' => false,
                'metadata' => ['channel' => 'online', 'failure_reason' => 'provider_declined', 'seeded' => true],
            ],
            // Nothing submitted yet — no payment attempt exists.
            OrderPaymentStatus::PENDING => null,
        };
    }

    /**
     * One active gateway per tenant for each selectable offline/online
     * provider (system_credit is never a payment_gateways row).
     */
    private function seedGateways(CarbonInterface $now): int
    {
        $tenants = DB::table('tenants')->pluck('id');
        $providers = [
            PaymentGatewayProvider::COD->value => ['label' => 'Cash on Delivery', 'sort_order' => 1],
            PaymentGatewayProvider::BANK_TRANSFER->value => ['label' => 'Bank Transfer', 'sort_order' => 2],
            PaymentGatewayProvider::PAYMOB->value => ['label' => 'Paymob Card', 'sort_order' => 3],
        ];
        $seeded = 0;

        foreach ($tenants as $tenantId) {
            foreach ($providers as $provider => $meta) {
                $existing = PaymentGateway::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('provider', $provider)
                    ->first();

                if ($existing === null) {
                    $gateway = new PaymentGateway;
                    $gateway->timestamps = false;
                    $gateway->forceFill([
                        'tenant_id' => $tenantId,
                        'provider' => $provider,
                        'label' => $meta['label'],
                        'is_active' => 1,
                        'config' => $provider === PaymentGatewayProvider::PAYMOB->value
                            ? ['api_key' => 'seed-api-key', 'integration_id' => 'seed-integration', 'hmac_secret' => 'seed-hmac']
                            : null,
                        'sort_order' => $meta['sort_order'],
                        'created_at' => $now,
                        'updated_at' => $now,
                    ])->saveQuietly();
                    $gateway->timestamps = true;
                    $seeded++;
                }
            }
        }

        return $seeded;
    }
}
