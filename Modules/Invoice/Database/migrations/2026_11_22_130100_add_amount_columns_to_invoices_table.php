<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * BE-2 item 2: stored amount columns on invoices.
 *
 * Definitions (documented, simple, recomputed by
 * `InvoiceService::recalculateAmounts()` under lock):
 *  - `amount_paid`    = Σ `payments.amount` captured against this invoice
 *                       (payment status paid / refunded / partial_refund).
 *  - `amount_credited` = Σ `credit_notes.grand_total` issued against this
 *                       invoice (refund credit notes AND order-cancellation
 *                       credit notes).
 *  - `amount_due`     = max(0, `grand_total` − `amount_paid` −
 *                       `amount_credited`). Credit notes on an unpaid
 *                       invoice therefore reduce the payable directly —
 *                       this is the "credited-before-payment" reduction.
 *
 * The backfill mirrors the same definitions using chunked query-builder
 * updates, so it never hydrates models (and never fires observers).
 */
return new class extends Migration
{
    private const CAPTURED_PAYMENT_STATUSES = [4, 6, 7]; // paid, refunded, partial_refund

    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            $table->decimal('amount_paid', 12, 2)->default(0)->after('grand_total');
            $table->decimal('amount_credited', 12, 2)->default(0)->after('amount_paid');
            $table->decimal('amount_due', 12, 2)->default(0)->after('amount_credited');
        });

        $this->backfill();
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            $table->dropColumn(['amount_paid', 'amount_credited', 'amount_due']);
        });
    }

    private function backfill(): void
    {
        DB::table('invoices')->orderBy('id')->chunkById(500, function ($invoices): void {
            foreach ($invoices as $invoice) {
                $paid = (string) DB::table('payments')
                    ->where('tenant_id', $invoice->tenant_id)
                    ->where('invoice_id', $invoice->id)
                    ->whereIn('status', self::CAPTURED_PAYMENT_STATUSES)
                    ->sum('amount');

                $credited = (string) DB::table('credit_notes')
                    ->where('tenant_id', $invoice->tenant_id)
                    ->where('invoice_id', $invoice->id)
                    ->sum('grand_total');

                $due = max(0, (int) bcmul((string) $invoice->grand_total, '100', 0)
                    - (int) bcmul($paid, '100', 0)
                    - (int) bcmul($credited, '100', 0));

                DB::table('invoices')->where('id', $invoice->id)->update([
                    'amount_paid' => bcadd($paid, '0', 2),
                    'amount_credited' => bcadd($credited, '0', 2),
                    'amount_due' => bcdiv((string) $due, '100', 2),
                ]);
            }
        });
    }
};
