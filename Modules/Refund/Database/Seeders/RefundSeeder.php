<?php

declare(strict_types=1);

namespace Modules\Refund\Database\Seeders;

use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Core\Database\Seeders\Concerns\SeedsWithUtcTimestamps;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Payment\App\Enums\PaymentStatus as PaymentPaymentStatus;
use Modules\Payment\App\Models\Payment;
use Modules\Refund\App\Enums\RefundDestination;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Refund\App\Models\Refund;
use Modules\Refund\App\Models\RefundItem;
use Modules\Refund\App\Models\RefundStatusHistory;

/**
 * Seeds deterministic refunds on top of the PaymentSeeder's settled payments.
 *
 * Mirrors the OrderSeeder refund lifecycle: orders whose payment_status is
 * REFUNDED (fully returned) or PARTIAL_REFUND (one line partially returned)
 * each get one SUCCEEDED refund, split across the order's items with bcmath
 * so per-line amounts always sum to the refund total. A small slice of
 * paid-paymob orders additionally gets in-flight refunds (PENDING /
 * MANUAL_PENDING / FAILED) so the admin list shows every status.
 *
 * Idempotent by (order_id, status, amount). Requires OrderSeeder and
 * PaymentSeeder to have run first.
 */
class RefundSeeder extends Seeder
{
    use ReportsSeederStatistics;
    use SeedsWithUtcTimestamps;

    public function run(): void
    {
        $orders = Order::withoutGlobalScopes()
            ->whereIn('payment_status', [
                \Modules\Order\App\Enums\PaymentStatus::REFUNDED->value,
                \Modules\Order\App\Enums\PaymentStatus::PARTIAL_REFUND->value,
            ])
            ->orderBy('tenant_id')
            ->orderBy('id')
            ->get();

        if ($orders->isEmpty()) {
            $this->command?->warn('RefundSeeder: no refunded/partially-refunded orders found; run OrderSeeder + PaymentSeeder first.');

            return;
        }

        $now = $this->seedNow();
        $created = 0;
        $itemsSeeded = 0;

        foreach ($orders as $order) {
            $payment = Payment::withoutGlobalScopes()
                ->where('order_id', $order->id)
                ->whereIn('status', [PaymentPaymentStatus::REFUNDED, PaymentPaymentStatus::PARTIAL_REFUND])
                ->orderBy('id')
                ->first();

            $refundAmount = $payment?->refunded_amount;

            if ($payment === null || $refundAmount === null || bccomp((string) $refundAmount, '0.00', 2) !== 1) {
                continue;
            }

            $existed = Refund::withoutGlobalScopes()
                ->where('order_id', $order->id)
                ->where('status', RefundStatus::SUCCEEDED)
                ->where('amount', (string) $refundAmount)
                ->exists();

            $refund = DB::transaction(function () use ($order, $payment, $refundAmount, $now, &$itemsSeeded): Refund {
                $refund = new Refund;
                $refund->timestamps = false;
                $refund->forceFill([
                    'tenant_id' => $order->tenant_id,
                    'payment_id' => $payment->id,
                    'order_id' => $order->id,
                    'refund_command_id' => null,
                    'provider_refund_id' => $payment->provider === \Modules\Payment\App\Enums\PaymentGatewayProvider::PAYMOB
                        ? 'SEED-REF-'.str_replace('-', '', (string) $order->order_number)
                        : null,
                    'amount' => (string) $refundAmount,
                    'currency_id' => $order->currency_id,
                    'reason' => 'Seed: customer returned the goods',
                    'failure_reason' => null,
                    'status' => RefundStatus::SUCCEEDED,
                    'destination' => RefundDestination::ORIGINAL_PAYMENT,
                    'settled_at' => $payment->refunded_at ?? $now,
                    'settled_by_type' => null,
                    'settled_by_id' => null,
                    'initiated_by_type' => null,
                    'initiated_by_id' => null,
                    'withdrawn_at' => null,
                    'withdrawn_by_type' => null,
                    'withdrawn_by_id' => null,
                    'created_at' => $payment->paid_at ?? $now,
                    'updated_at' => $now,
                ])->saveQuietly();
                $refund->timestamps = true;

                $itemsSeeded += $this->seedItems($refund, $order, (string) $refundAmount, $payment->paid_at ?? $now, $now);

                $this->seedHistory($refund, RefundStatus::SUCCEEDED, $now);

                return $refund;
            });

            $existed ? $this->duplicates++ : $created++;
        }

        $inFlight = $this->seedInFlight($now);

        $this->seedStatistics('RefundSeeder', [
            'Orders covered' => $orders->count(),
            'Settled refunds created' => $created,
            'In-flight refunds seeded' => $inFlight,
            'Refund items seeded' => $itemsSeeded,
            'Refunds in database' => Refund::withoutGlobalScopes()->count(),
        ]);
    }

    private int $duplicates = 0;

    /**
     * Splits the refund amount across the order's refunded lines with bcmath,
     * mirroring RefundService allocation: amount = line_total share, tax on
     * top is already inside line_total for seeded orders.
     */
    private function seedItems(Refund $refund, Order $order, string $amount, $createdAt, $now): int
    {
        $lines = OrderItem::withoutGlobalScopes()
            ->where('order_id', $order->id)
            ->orderBy('id')
            ->get();

        if ($lines->isEmpty()) {
            return 0;
        }

        $linesTotal = $lines->sum(fn (OrderItem $line) => (float) $line->line_total);
        if ($linesTotal <= 0) {
            return 0;
        }

        $remaining = $amount;
        $seeded = 0;
        $last = $lines->count() - 1;

        foreach ($lines as $index => $line) {
            if ($index === $last) {
                $lineAmount = $remaining;
            } else {
                $lineAmount = bcmul((string) $line->line_total, bcdiv($amount, (string) $linesTotal, 6), 2);
                $remaining = bcsub($remaining, $lineAmount, 2);
            }

            $quantity = (int) ceil((float) bcmul((string) $line->quantity, bcdiv($amount, (string) $linesTotal, 6), 0));
            $quantity = max(1, min($quantity, (int) $line->quantity));

            $item = new RefundItem;
            $item->timestamps = false;
            $item->forceFill([
                'refund_id' => $refund->id,
                'order_item_id' => $line->id,
                'quantity' => $quantity,
                'amount' => $lineAmount,
                'tax_amount' => '0.00',
                'created_at' => $createdAt,
                'updated_at' => $now,
            ])->saveQuietly();
            $seeded++;
        }

        return $seeded;
    }

    private function seedHistory(Refund $refund, RefundStatus $to, $now): void
    {
        RefundStatusHistory::withoutGlobalScopes()->create([
            'refund_id' => $refund->id,
            'tenant_id' => $refund->tenant_id,
            'from_status' => null,
            'to_status' => $to->value,
            'comment' => 'Seed: refund settled',
            'changed_by_type' => null,
            'changed_by_id' => null,
            'created_at' => $now,
        ]);
    }

    /**
     * One in-flight refund per tenant against a paid paymob payment, cycling
     * PENDING → MANUAL_PENDING → FAILED → WALLET-pending by index so the
     * admin list exercises every status chip.
     */
    private function seedInFlight($now): int
    {
        $tenants = DB::table('tenants')->orderBy('id')->pluck('id');
        $cycle = [
            ['status' => RefundStatus::PENDING, 'destination' => RefundDestination::ORIGINAL_PAYMENT, 'reason' => 'Seed: provider refund in progress'],
            ['status' => RefundStatus::MANUAL_PENDING, 'destination' => RefundDestination::ORIGINAL_PAYMENT, 'reason' => 'Seed: manual bank refund awaiting confirmation'],
            ['status' => RefundStatus::FAILED, 'destination' => RefundDestination::ORIGINAL_PAYMENT, 'reason' => 'Seed: provider declined the refund'],
            ['status' => RefundStatus::PENDING, 'destination' => RefundDestination::WALLET, 'reason' => 'Seed: wallet credit in progress'],
        ];
        $seeded = 0;

        foreach ($tenants as $index => $tenantId) {
            $spec = $cycle[$index % count($cycle)];

            $payment = Payment::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('status', PaymentPaymentStatus::PAID)
                ->where('provider', \Modules\Payment\App\Enums\PaymentGatewayProvider::PAYMOB)
                ->orderByDesc('amount')
                ->first();

            if ($payment === null) {
                continue;
            }

            $exists = Refund::withoutGlobalScopes()
                ->where('order_id', $payment->order_id)
                ->whereIn('status', [RefundStatus::PENDING, RefundStatus::MANUAL_PENDING, RefundStatus::FAILED])
                ->exists();

            if ($exists) {
                continue;
            }

            // Keep headroom honest: never exceed the payment amount.
            $amount = bcmul((string) $payment->amount, '0.10', 2);
            if (bccomp($amount, '0.00', 2) !== 1) {
                continue;
            }

            $refund = new Refund;
            $refund->timestamps = false;
            $refund->forceFill([
                'tenant_id' => $tenantId,
                'payment_id' => $payment->id,
                'order_id' => $payment->order_id,
                'refund_command_id' => null,
                'provider_refund_id' => $spec['status'] === RefundStatus::PENDING && $spec['destination'] === RefundDestination::ORIGINAL_PAYMENT
                    ? 'SEED-REF-INFLIGHT-'.$tenantId
                    : null,
                'amount' => $amount,
                'currency_id' => $payment->currency_id,
                'reason' => $spec['reason'],
                'failure_reason' => $spec['status'] === RefundStatus::FAILED ? 'Seed: provider_declined' : null,
                'status' => $spec['status'],
                'destination' => $spec['destination'],
                'settled_at' => null,
                'settled_by_type' => null,
                'settled_by_id' => null,
                'initiated_by_type' => null,
                'initiated_by_id' => null,
                'withdrawn_at' => null,
                'withdrawn_by_type' => null,
                'withdrawn_by_id' => null,
                'created_at' => $now->copy()->subDay(),
                'updated_at' => $now,
            ])->saveQuietly();
            $refund->timestamps = true;

            $this->seedHistory($refund, $spec['status'], $now);
            $seeded++;
        }

        return $seeded;
    }
}
