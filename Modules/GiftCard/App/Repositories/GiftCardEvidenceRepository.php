<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Repositories;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;
use Modules\GiftCard\App\Contracts\GiftCardEvidenceRepositoryInterface;
use Modules\GiftCard\App\Contracts\GiftCardOperationsRepositoryInterface;
use Modules\GiftCard\App\Contracts\GiftCardRepositoryInterface;
use Modules\GiftCard\App\Enums\GiftCardPurchaseStatus;
use Modules\GiftCard\App\Enums\GiftCardReservationStatus;
use Modules\GiftCard\App\Enums\GiftCardTransactionType;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Enums\PaymentStatusCode;
use Modules\Refund\App\Enums\RefundFundingRail;
use Modules\Refund\App\Enums\RefundStatus;

final readonly class GiftCardEvidenceRepository implements GiftCardEvidenceRepositoryInterface
{
    public function __construct(
        private GiftCardOperationsRepositoryInterface $operations,
        private GiftCardRepositoryInterface $cards,
    ) {}

    public function cardsWithTotals(int $tenantId): EloquentBuilder
    {
        return $this->cards->queryForTenant($tenantId)->whereNull('legacy_quarantined_at')
            ->select('gift_cards.id', 'gift_cards.public_id', 'gift_cards.currency_id', 'gift_cards.current_balance',
                'gift_cards.code_prefix', 'gift_cards.code_last_four', 'gift_cards.lifecycle_status')
            ->withSum(['transactions as ledger_balance' => fn ($query) => $query->where('gift_card_transactions.tenant_id', $tenantId)], 'amount')
            ->withSum(['reservations as active_reserved' => fn ($query) => $query->where('gift_card_reservations.tenant_id', $tenantId)
                ->where('status', GiftCardReservationStatus::ACTIVE->value)], 'amount')
            ->withSum(['transactions as redeemed_ledger' => fn ($query) => $query->where('gift_card_transactions.tenant_id', $tenantId)
                ->where('entry_type', GiftCardTransactionType::REDEMPTION_DEBIT->value)], 'amount')
            ->withSum(['transactions as restored_ledger' => fn ($query) => $query->where('gift_card_transactions.tenant_id', $tenantId)
                ->where('entry_type', GiftCardTransactionType::RESTORATION_CREDIT->value)
                ->where(fn ($source) => $source->whereNull('source_event_key')->orWhere('source_event_key', 'not like', 'replacement:%'))], 'amount')
            ->withSum(['redemptions as redeemed_allocated' => fn ($query) => $query->where('order_gift_card_redemptions.tenant_id', $tenantId)], 'amount_used')
            ->withSum(['redemptions as restored_allocated' => fn ($query) => $query->where('order_gift_card_redemptions.tenant_id', $tenantId)], 'restored_amount')
            ->selectSub(
                DB::table('gift_card_refund_allocations as a')->where('a.tenant_id', $tenantId)
                    ->join('order_gift_card_redemptions as r', fn ($join) => $join->on('r.id', '=', 'a.order_gift_card_redemption_id')
                        ->on('r.tenant_id', '=', 'a.tenant_id'))
                    ->join('gift_card_transactions as t', fn ($join) => $join->on('t.id', '=', 'a.credit_transaction_id')
                        ->on('t.tenant_id', '=', 'a.tenant_id'))
                    ->whereColumn('r.gift_card_id', 'gift_cards.id')
                    ->where('t.source_event_key', 'like', 'replacement:%')
                    ->selectRaw('SUM(a.amount)'),
                'replacement_restored',
            );
    }

    public function journal(int $tenantId, int $cardId): iterable
    {
        // A debit links to at most one redemption. Keep mismatched card IDs visible to reconciliation.
        return DB::table('gift_card_transactions as t')
            ->leftJoin('order_gift_card_redemptions as r', fn ($join) => $join
                ->on('r.gift_card_transaction_id', '=', 't.id')->on('r.tenant_id', '=', 't.tenant_id'))
            ->where('t.tenant_id', $tenantId)->where('t.gift_card_id', $cardId)
            ->select('t.id', 't.currency_id', 't.amount', 't.balance_before', 't.balance_after', 't.entry_type', 't.actor_id',
                'r.gift_card_id as redeemed_card_id', 'r.currency_id as redeemed_currency_id', 'r.amount_used')
            ->lazyById(300, 't.id', 'id');
    }

    public function redemptions(int $tenantId, int $cardId): iterable
    {
        return DB::table('order_gift_card_redemptions as r')
            ->leftJoin('gift_card_transactions as t', fn ($join) => $join
                ->on('t.id', '=', 'r.gift_card_transaction_id')->on('t.tenant_id', '=', 'r.tenant_id')
                ->on('t.gift_card_id', '=', 'r.gift_card_id')->where('t.entry_type', GiftCardTransactionType::REDEMPTION_DEBIT->value))
            ->leftJoin('orders as o', fn ($join) => $join->on('o.id', '=', 'r.order_id')->on('o.tenant_id', '=', 'r.tenant_id'))
            ->where('r.tenant_id', $tenantId)->where('r.gift_card_id', $cardId)
            ->select('r.id', 'r.order_id', 'r.currency_id', 'r.amount_used', 'r.restored_amount',
                't.id as debit_id', 't.currency_id as debit_currency_id', 'o.id as matched_order_id', 'o.currency_id as order_currency_id')
            ->lazyById(300, 'r.id', 'id');
    }

    public function reservations(int $tenantId, int $cardId): LazyCollection
    {
        // Unique (order_id, gift_card_id) keeps one row per hold, including broken links.
        return DB::table('gift_card_reservations as h')
            ->leftJoin('order_gift_card_redemptions as r', fn ($join) => $join
                ->on('r.order_id', '=', 'h.order_id')->on('r.tenant_id', '=', 'h.tenant_id')
                ->on('r.gift_card_id', '=', 'h.gift_card_id')->on('r.currency_id', '=', 'h.currency_id')
                ->on('r.amount_used', '=', 'h.amount'))
            ->where('h.tenant_id', $tenantId)->where('h.gift_card_id', $cardId)
            ->whereIn('h.status', [GiftCardReservationStatus::ACTIVE->value, GiftCardReservationStatus::CONSUMED->value])
            ->select('h.id', 'h.order_id', 'h.currency_id', 'h.amount', 'h.status', 'h.expires_at', 'h.consumption_transaction_id',
                'r.id as redemption_id', 'r.gift_card_transaction_id as debit_id')
            ->lazyById(300, 'h.id', 'id');
    }

    public function observations(int $tenantId): iterable
    {
        yield from $this->orderObservations($tenantId);
        yield from $this->refundObservations($tenantId);
        yield from $this->purchaseObservations($tenantId);
        yield from $this->orphanObservations($tenantId);
    }

    private function orderObservations(int $tenantId): iterable
    {
        $captured = $this->source('order_gift_card_redemptions', $tenantId)
            ->whereColumn('order_id', 'orders.id')->whereColumn('currency_id', 'orders.currency_id')
            ->selectRaw('SUM(amount_used)');
        $retained = $this->source('gift_card_reservations', $tenantId)
            ->whereColumn('order_id', 'orders.id')->whereColumn('currency_id', 'orders.currency_id')
            ->where('status', GiftCardReservationStatus::ACTIVE->value)->selectRaw('SUM(amount)');
        $missing = DB::table('payments as p')->where('p.tenant_id', $tenantId)
            ->whereColumn('p.invoice_id', 'orders.invoice_id')->where('p.metadata->has_order_allocations', true)
            ->whereIn('p.status', [PaymentStatusCode::PAID->value, PaymentStatusCode::PARTIAL_REFUND->value, PaymentStatusCode::REFUNDED->value])
            ->whereNotExists(fn (Builder $query) => $query->selectRaw('1')->from('payment_intent_order_allocations as a')
                ->where('a.tenant_id', $tenantId)->whereColumn('a.order_id', 'orders.id')
                ->whereColumn('a.payment_intent_id', 'p.payment_intent_id'))
            ->select('p.id')->orderBy('p.id')->limit(1);
        $orders = $this->source('orders', $tenantId)->where('gift_card_total', '>', 0)
            ->select('id', 'currency_id', 'invoice_id', 'status', 'payment_status', 'internal_tenders_committed_at',
                'settlement_completed_at', 'gift_card_total')
            ->selectSub($captured, 'captured')->selectSub($retained, 'retained')->selectSub($missing, 'missing_payment_id');

        foreach ($orders->lazyById(200)->chunk(200) as $batch) {
            $allocations = DB::table('payment_intent_order_allocations as a')
                ->leftJoin('payment_intents as i', fn ($join) => $join->on('i.id', '=', 'a.payment_intent_id')->on('i.tenant_id', '=', 'a.tenant_id'))
                ->where('a.tenant_id', $tenantId)->whereIn('a.order_id', $batch->pluck('id')->all())
                ->select('a.id', 'a.order_id', 'a.payment_intent_id', 'a.gift_card_amount', 'a.currency_id',
                    'i.currency_id as intent_currency', 'i.invoice_id as intent_invoice', 'i.order_id as intent_order')
                ->orderBy('a.id')->get()->groupBy('order_id');
            yield from $this->checkOrders($batch, $allocations);
        }
    }

    private function checkOrders(iterable $orders, Collection $allocations): iterable
    {
        foreach ($orders as $order) {
            $references = ['order_id' => (int) $order->id, 'currency_id' => (int) $order->currency_id];
            $expected = $this->money($order->gift_card_total);
            $captured = $this->money($order->captured);
            $captureDue = $order->internal_tenders_committed_at || $order->settlement_completed_at
                || in_array((int) $order->payment_status, [
                    PaymentStatusCode::PAID->value, PaymentStatusCode::PARTIAL_REFUND->value, PaymentStatusCode::REFUNDED->value,
                ], true);
            if ($captureDue && (int) $order->status !== OrderStatusCode::CANCELLED->value && bccomp($expected, $captured, 2) !== 0) {
                yield $this->finding('order_redemption_mismatch', 'order:'.$order->id, $expected, $captured, $references);
            }

            $retained = $this->money($order->retained);
            $total = bcadd($retained, $captured, 2);
            if (bccomp($total, $expected, 2) > 0) {
                yield $this->finding('order_tender_overcommitted', 'order:'.$order->id, $expected, $total, $references);
            }

            foreach ($allocations->get($order->id, []) as $allocation) {
                if ((int) $allocation->currency_id !== (int) $order->currency_id
                    || (int) $allocation->intent_currency !== (int) $order->currency_id
                    || ($order->invoice_id !== null && (int) $allocation->intent_invoice !== (int) $order->invoice_id)
                    || ($order->invoice_id === null && (int) $allocation->intent_order !== (int) $order->id)
                    || bccomp($expected, $this->money($allocation->gift_card_amount), 2) !== 0) {
                    yield $this->finding('payment_allocation_mismatch', 'allocation:'.$allocation->id, $expected,
                        $this->money($allocation->gift_card_amount), $references + ['payment_intent_id' => (int) $allocation->payment_intent_id]);
                }
            }

            if ($order->missing_payment_id !== null && (int) $order->status !== OrderStatusCode::CANCELLED->value) {
                yield $this->finding('payment_allocation_missing', 'order:'.$order->id, $expected, '0.00',
                    $references + ['payment_id' => (int) $order->missing_payment_id]);
            }
        }
    }

    private function refundObservations(int $tenantId): iterable
    {
        $refunds = $this->source('refunds', $tenantId)->where('funding_rail', RefundFundingRail::GIFT_CARD->value)
            ->where('status', RefundStatus::SUCCEEDED->value);
        foreach ($refunds->lazyById() as $refund) {
            $expected = $this->money($refund->amount);
            $total = '0.00';
            $references = ['refund_id' => (int) $refund->id, 'order_id' => (int) $refund->order_id, 'currency_id' => (int) $refund->currency_id];
            $allocations = DB::table('gift_card_refund_allocations as a')
                ->leftJoin('order_gift_card_redemptions as r', fn ($join) => $join->on('r.id', '=', 'a.order_gift_card_redemption_id')->on('r.tenant_id', '=', 'a.tenant_id'))
                ->leftJoin('gift_card_transactions as t', fn ($join) => $join->on('t.id', '=', 'a.credit_transaction_id')->on('t.tenant_id', '=', 'a.tenant_id'))
                ->where('a.tenant_id', $tenantId)->where('a.refund_id', $refund->id)
                ->select('a.id', 'a.amount', 'a.currency_id', 'a.order_gift_card_redemption_id', 'r.order_id',
                    'r.gift_card_id as original_card_id', 'r.currency_id as redemption_currency', 't.source_event_key',
                    't.amount as credit_amount', 't.currency_id as credit_currency', 't.entry_type', 't.gift_card_id');
            foreach ($allocations->lazyById(100, 'a.id', 'id') as $allocation) {
                $amount = $this->money($allocation->amount);
                $destination = (int) $allocation->gift_card_id === (int) $allocation->original_card_id ? 'refund:' : 'replacement:';
                $expectedSource = $destination.$refund->id.':'.$allocation->order_gift_card_redemption_id;
                if ($allocation->source_event_key !== $expectedSource
                    || (int) $allocation->order_id !== (int) $refund->order_id
                    || (int) $allocation->currency_id !== (int) $refund->currency_id
                    || (int) $allocation->redemption_currency !== (int) $refund->currency_id
                    || (int) $allocation->credit_currency !== (int) $refund->currency_id
                    || (int) $allocation->entry_type !== GiftCardTransactionType::RESTORATION_CREDIT->value
                    || bccomp($amount, $this->money($allocation->credit_amount), 2) !== 0) {
                    yield $this->finding('refund_credit_evidence_mismatch', 'allocation:'.$allocation->id, $amount,
                        $this->money($allocation->credit_amount), $references);
                    continue;
                }
                $total = bcadd($total, $amount, 2);
            }
            if (bccomp($expected, $total, 2) !== 0) {
                yield $this->finding('settled_refund_allocation_mismatch', 'refund:'.$refund->id, $expected, $total, $references);
            }
        }
    }

    private function purchaseObservations(int $tenantId): iterable
    {
        $settled = [PaymentStatusCode::PAID->value, PaymentStatusCode::REFUNDED->value, PaymentStatusCode::PARTIAL_REFUND->value];
        $purchases = $this->source('gift_card_purchases', $tenantId)->whereIn('status', [
            GiftCardPurchaseStatus::PENDING_PAYMENT->value, GiftCardPurchaseStatus::ACTIVE->value, GiftCardPurchaseStatus::CANCELLED->value,
        ]);
        foreach ($purchases->lazyById() as $purchase) {
            $expected = $this->money($purchase->amount);
            $subject = 'purchase:'.$purchase->id;
            $refs = ['order_id' => (int) $purchase->order_id, 'currency_id' => (int) $purchase->currency_id,
                'purchase_public_id' => $purchase->public_id];
            $payments = $this->source('payments', $tenantId)->where('invoice_id', $purchase->invoice_id)->whereIn('status', $settled);
            if ((int) $purchase->status !== GiftCardPurchaseStatus::ACTIVE->value) {
                $paid = $payments->orderBy('id')->first(['id', 'amount']);
                if ($paid !== null) {
                    yield $this->finding('paid_purchase_not_activated', $subject, $expected, '0.00', $refs + ['payment_id' => (int) $paid->id]);
                }

                continue;
            }

            $payment = $payments->where('id', $purchase->payment_id)->where('currency_id', $purchase->currency_id)->first(['id', 'amount']);
            $captured = $this->money($payment?->amount);
            $actual = $this->money($this->source('gift_card_transactions', $tenantId)->where('gift_card_id', $purchase->gift_card_id)
                ->where('currency_id', $purchase->currency_id)->where('entry_type', GiftCardTransactionType::ACTIVATION_CREDIT->value)->sum('amount'));
            if ($payment === null || bccomp($captured, $expected, 2) !== 0 || bccomp($actual, $expected, 2) !== 0) {
                yield $this->finding('purchase_funding_mismatch', $subject, $expected, $actual, $refs + [
                    'payment_id' => $purchase->payment_id, 'captured_amount' => $captured,
                ]);
            }
        }
    }

    private function orphanObservations(int $tenantId): iterable
    {
        foreach (['gift_card_transactions', 'gift_card_reservations', 'order_gift_card_redemptions'] as $table) {
            $missingCard = $this->source($table, $tenantId)
                ->whereNotExists(fn (Builder $query) => $query->selectRaw('1')->from('gift_cards as c')
                    ->where('c.tenant_id', $tenantId)->whereColumn('c.id', $table.'.gift_card_id'));
            foreach ($missingCard->select('id', 'currency_id')->lazyById() as $row) {
                yield $this->finding('orphan_gift_card_evidence', $table.':'.$row->id, null, null,
                    ['currency_id' => $row->currency_id, 'source' => $table, 'reference_id' => (int) $row->id]);
            }
        }
    }

    private function source(string $table, int $tenantId): Builder
    {
        return $this->operations->source($table, $tenantId);
    }

    private function money(mixed $value): string
    {
        return bcadd((string) ($value ?? '0'), '0', 2);
    }

    private function finding(string $rule, string $subject, ?string $expected, ?string $actual, array $evidence): array
    {
        return compact('rule', 'subject', 'expected', 'actual', 'evidence');
    }
}
