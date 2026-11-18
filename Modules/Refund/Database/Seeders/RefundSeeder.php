<?php

declare(strict_types=1);

namespace Modules\Refund\Database\Seeders;

use Modules\Order\App\Enums\PaymentStatusCode;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Core\Database\Seeders\Concerns\SeedsWithUtcTimestamps;
use Modules\Order\App\Enums\PaymentStatus;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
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
                PaymentStatusCode::REFUNDED->value,
                PaymentStatusCode::PARTIAL_REFUND->value,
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
                ->where(function ($query) use ($order): void {
                    $query->where('order_id', $order->id);

                    if ($order->invoice_id !== null) {
                        $query->orWhere('invoice_id', $order->invoice_id);
                    }
                })
                ->whereIn('status', [PaymentStatusCode::REFUNDED->value, PaymentStatusCode::PARTIAL_REFUND->value])
                ->orderBy('id')
                ->first();

            if ($payment === null) {
                continue;
            }

            $existing = Refund::withoutGlobalScopes()
                ->where('order_id', $order->id)
                ->where('status', RefundStatus::SUCCEEDED)
                ->first();

            if ($existing !== null) {
                $this->duplicates++;

                continue;
            }

            $allocated = (string) Refund::withoutGlobalScopes()
                ->where('payment_id', $payment->id)
                ->where('status', RefundStatus::SUCCEEDED)
                ->sum('amount');
            $available = bcsub((string) $payment->refunded_amount, $allocated, 2);
            $refundAmount = bccomp((string) $order->refunded_total, $available, 2) <= 0
                ? (string) $order->refunded_total
                : $available;

            if (bccomp($refundAmount, '0.00', 2) !== 1) {
                continue;
            }

            $refund = DB::transaction(function () use ($order, $payment, $refundAmount, $now, &$itemsSeeded): Refund {
                $refund = new Refund;
                $refund->timestamps = false;
                $refund->forceFill([
                    'tenant_id' => $order->tenant_id,
                    'payment_id' => $payment->id,
                    'order_id' => $order->id,
                    'refund_command_id' => null,
                    'provider_refund_id' => $payment->provider === PaymentGatewayProvider::PAYMOB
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

            $created++;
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
     * Splits the gross refund across lines with bcmath, then records the same
     * net/tax decomposition used by RefundService and CreditNoteService.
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

        $linesTotal = $lines->reduce(
            fn (string $total, OrderItem $line): string => bcadd($total, (string) $line->line_total, 2),
            '0.00',
        );
        if (bccomp($linesTotal, '0.00', 2) !== 1) {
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

            $lineTax = bcmul((string) $line->tax_amount, (string) $line->quantity, 4);
            $taxRatio = bccomp((string) $line->line_total, '0.00', 2) === 1
                ? bcdiv($lineTax, (string) $line->line_total, 8)
                : '0.00000000';
            $taxAmount = bcmul($lineAmount, $taxRatio, 2);
            $netAmount = bcsub($lineAmount, $taxAmount, 2);
            $unitGross = bcdiv((string) $line->line_total, (string) $line->quantity, 4);
            $quantity = bccomp($lineAmount, (string) $line->line_total, 2) >= 0
                ? (int) $line->quantity
                : (bccomp($unitGross, '0.0000', 4) === 1 ? (int) bcdiv($lineAmount, $unitGross, 0) : (int) $line->quantity);

            $item = new RefundItem;
            $item->timestamps = false;
            $item->forceFill([
                'refund_id' => $refund->id,
                'order_item_id' => $line->id,
                'quantity' => $quantity,
                'amount' => $netAmount,
                'tax_amount' => $taxAmount,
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
                ->where('status', PaymentStatusCode::PAID->value)
                ->where('provider', PaymentGatewayProvider::PAYMOB)
                ->orderByDesc('amount')
                ->first();

            if ($payment === null) {
                continue;
            }

            $order = $payment->affectedOrders()->first();

            if (! $order instanceof Order) {
                continue;
            }

            $exists = Refund::withoutGlobalScopes()
                ->where('order_id', $order->id)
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
                'order_id' => $order->id,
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
