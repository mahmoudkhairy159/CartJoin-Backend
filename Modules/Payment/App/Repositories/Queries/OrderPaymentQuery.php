<?php

declare(strict_types=1);

namespace Modules\Payment\App\Repositories\Queries;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Query;
use Illuminate\Support\Facades\DB;
use Modules\Payment\App\DTOs\OrderTenderTotals;

final class OrderPaymentQuery
{
    /** A single snapshot for the caller's scoped orders. Before v4, gross already included loyalty. */
    public static function tenderTotals(Builder $orders): OrderTenderTotals
    {
        $totals = $orders->selectRaw('COALESCE(SUM(grand_total), 0) AS gross,
                COALESCE(SUM(gift_card_total), 0) AS gift, COALESCE(SUM(wallet_total), 0) AS wallet,
                COALESCE(SUM(CASE WHEN pricing_snapshot_version >= 4 THEN loyalty_discount_total ELSE 0 END), 0) AS loyalty')
            ->toBase()->first();

        return new OrderTenderTotals(
            (string) $totals->gross,
            (string) $totals->gift,
            (string) $totals->wallet,
            (string) $totals->loyalty,
        );
    }

    public static function restrict(Builder $payments, int $orderId): void
    {
        $payments->whereExists(function (Query $order) use ($orderId): void {
            $order->selectRaw('1')->from('orders as linked_order')
                ->where('linked_order.id', $orderId)
                ->whereColumn('linked_order.tenant_id', 'payments.tenant_id')
                ->where(function (Query $link) use ($orderId): void {
                    $link->whereColumn('payments.order_id', 'linked_order.id')
                        ->orWhere(function (Query $invoice) use ($orderId): void {
                            $invoice->whereNull('payments.order_id')
                                ->whereColumn('payments.invoice_id', 'linked_order.invoice_id')
                                ->whereExists(DB::table('invoices')->selectRaw('1')
                                    ->whereColumn('invoices.id', 'payments.invoice_id')
                                    ->whereColumn('invoices.tenant_id', 'payments.tenant_id'))
                                ->where(function (Query $attempt) use ($orderId): void {
                                    $attempt->whereExists(self::allocationForOrder($orderId))
                                        ->orWhere(function (Query $historical): void {
                                            // An attempt declaring a snapshot must have a usable allocation.
                                            $historical->whereNotExists(self::attemptAllocations()->selectRaw('1'))
                                                ->where(function (Query $metadata): void {
                                                    $metadata->whereNull('payments.metadata->has_order_allocations')
                                                        ->orWhere('payments.metadata->has_order_allocations', '!=', true);
                                                });
                                        });
                                });
                        });
                });
        });
    }

    public static function selectAmount(Builder $payments, int $orderId): void
    {
        // A scalar correlated select preserves one row per payment, including pagination counts.
        $payments->addSelect(['order_external_amount' => self::allocationForOrder($orderId)])
            ->withCasts(['order_external_amount' => 'decimal:2']);
    }

    private static function allocationForOrder(int $orderId): Query
    {
        return self::attemptAllocations()->select('allocation.external_amount')
            ->where('allocation.order_id', $orderId)
            ->whereColumn('allocation.currency_id', 'payments.currency_id')
            ->whereExists(DB::table('payment_intents as linked_intent')->selectRaw('1')
                ->whereColumn('linked_intent.id', 'allocation.payment_intent_id')
                ->whereColumn('linked_intent.tenant_id', 'payments.tenant_id')
                ->whereColumn('linked_intent.invoice_id', 'payments.invoice_id')
                ->whereColumn('linked_intent.currency_id', 'payments.currency_id'));
    }

    private static function attemptAllocations(): Query
    {
        return DB::table('payment_intent_order_allocations as allocation')
            ->whereColumn('allocation.tenant_id', 'payments.tenant_id')
            ->whereColumn('allocation.payment_intent_id', 'payments.payment_intent_id');
    }
}
