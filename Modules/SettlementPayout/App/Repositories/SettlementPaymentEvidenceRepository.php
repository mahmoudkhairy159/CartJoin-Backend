<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Modules\Commission\App\Enums\CommissionStatus;
use Modules\Order\App\Enums\PaymentStatusCode;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Refund\App\Enums\RefundDestination;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\SettlementPayout\App\Contracts\SettlementPaymentEvidenceRepositoryInterface;
use Modules\SettlementPayout\App\Enums\SettlementPaymentEvidenceKind as Kind;
use Modules\SettlementPayout\App\Models\SettlementPaymentEvidence;

final class SettlementPaymentEvidenceRepository implements SettlementPaymentEvidenceRepositoryInterface
{
    private function forTenant(int $tenantId): Builder
    {
        return SettlementPaymentEvidence::query()->where('tenant_id', $tenantId);
    }

    public function order(int $tenantId, int $orderId): ?object
    {
        return DB::table('orders')->where('tenant_id', $tenantId)->where('id', $orderId)->whereNotNull('vendor_id')->first();
    }

    private function capturedPayments(): QueryBuilder
    {
        return DB::table('payments as p')->whereNotNull('p.paid_at')->whereIn('p.status', [
            PaymentStatusCode::PAID->value, PaymentStatusCode::PARTIAL_REFUND->value, PaymentStatusCode::REFUNDED->value,
        ]);
    }

    public function capturedPayment(int $tenantId, int $paymentId, object $order): ?object
    {
        $payments = $this->capturedPayments()->where('p.tenant_id', $tenantId)
            ->where('p.currency_id', $order->currency_id)->where(function ($owner) use ($order): void {
                $owner->where('p.order_id', $order->id);
                if ($order->invoice_id !== null) {
                    $owner->orWhere(fn ($invoice) => $invoice->whereNull('p.order_id')->where('p.invoice_id', $order->invoice_id));
                }
            })->limit(2)->lockForUpdate()->get();

        return $payments->count() === 1 && (int) $payments->first()->id === $paymentId ? $payments->first() : null;
    }

    public function allocation(int $tenantId, object $order, object $payment): ?object
    {
        return DB::table('payment_intent_order_allocations')->where('tenant_id', $tenantId)
            ->where('order_id', $order->id)->where('payment_intent_id', $payment->payment_intent_id)
            ->where('currency_id', $order->currency_id)->first();
    }

    public function isSharedPayment(object $payment): bool
    {
        return $payment->order_id === null && DB::table('orders')->where('tenant_id', $payment->tenant_id)
            ->where('invoice_id', $payment->invoice_id)->limit(2)->pluck('id')->count() > 1;
    }

    public function movementAllocations(SettlementPaymentEvidence $entry): iterable
    {
        return $this->forTenant((int) $entry->tenant_id)->where('payment_id', $entry->payment_id)
            ->where('case_reference', $entry->case_reference)->where('kind', $entry->kind->value)
            ->when($entry->kind === Kind::CHARGEBACK_REVERSAL, fn (Builder $rows) => $rows->where('movement_reference', $entry->movement_reference))
            ->when($entry->exists, fn (Builder $rows) => $rows->whereKeyNot($entry->id))
            ->where(fn (Builder $rows) => $rows->whereNull('approved')->orWhere('approved', 1))->cursor();
    }

    public function movementHasConflictingIdentity(SettlementPaymentEvidence $entry): bool
    {
        return $this->forTenant((int) $entry->tenant_id)->where('movement_reference', $entry->movement_reference)
            ->where(fn (Builder $rows) => $rows->where('payment_id', '!=', $entry->payment_id)
                ->orWhere('case_reference', '!=', $entry->case_reference)->orWhere('kind', '!=', $entry->kind->value))
            ->where(fn (Builder $rows) => $rows->whereNull('approved')->orWhere('approved', 1))->exists();
    }

    public function sharedMovementGroupsForOrders(int $tenantId, array $orderIds): iterable
    {
        foreach (array_chunk($orderIds, 250) as $ids) {
            $affected = DB::table('orders as o')->join('payments as p', function ($join): void {
                $join->on('p.tenant_id', '=', 'o.tenant_id')->on('p.currency_id', '=', 'o.currency_id')
                    ->on(fn ($scope) => $scope->on('p.order_id', '=', 'o.id')->orOn(fn ($invoice) => $invoice->whereNull('p.order_id')->on('p.invoice_id', '=', 'o.invoice_id')));
            })->where('o.tenant_id', $tenantId)->whereIn('o.id', $ids)->select('p.id');
            yield from $this->forTenant($tenantId)->whereIn('payment_id', $affected)->whereNotNull('movement_reference')
                ->where(fn (Builder $rows) => $rows->whereNull('approved')->orWhere('approved', 1))->get()
                ->groupBy(fn (SettlementPaymentEvidence $entry): string => $entry->payment_id.':'.$entry->movement_reference);
        }
    }

    private function orderRefunds(int $tenantId, int $orderId): QueryBuilder
    {
        return DB::table('refunds')->where('tenant_id', $tenantId)->where('order_id', $orderId);
    }

    public function refundAmounts(int $tenantId, int $orderId, ?int $refundId = null): iterable
    {
        return DB::table('refund_items as item')->joinSub(
            $this->orderRefunds($tenantId, $orderId)->where('status', RefundStatus::SUCCEEDED->value)
                ->when($refundId !== null, fn ($query) => $query->where('id', $refundId)), 'r', 'r.id', '=', 'item.refund_id',
        )->get(['item.amount', 'item.tax_amount']);
    }

    public function saleAmounts(int $tenantId, int $vendorId, int $currencyId, int $orderId): iterable
    {
        $items = DB::table('order_items')->where('tenant_id', $tenantId)->where('order_id', $orderId);
        $sales = DB::table('order_item_commissions')->where('tenant_id', $tenantId)->where('vendor_id', $vendorId)
            ->where('currency_id', $currencyId)->where('order_id', $orderId)
            ->whereIn('order_item_id', (clone $items)->select('id'))->where(function (QueryBuilder $query): void {
                $query->whereIn('status', [CommissionStatus::AVAILABLE->value, CommissionStatus::SETTLED->value])
                    ->orWhere(fn (QueryBuilder $reversed) => $reversed->where('status', CommissionStatus::REVERSED->value)
                        ->where(fn (QueryBuilder $funded) => $funded->whereNotNull('available_at')->orWhereNotNull('settled_at')));
            })->get(['gross_amount']);

        return $sales->count() === $items->count() ? $sales : [];
    }

    public function codOrders(int $tenantId, array $orderIds): iterable
    {
        foreach (array_chunk($orderIds, 300) as $ids) {
            yield from DB::table('orders as o')->where('o.tenant_id', $tenantId)->whereIn('o.id', $ids)
                ->whereExists($this->capturedPayments()->selectRaw('1')->whereColumn('p.tenant_id', 'o.tenant_id')
                    ->where('p.provider', PaymentGatewayProvider::COD->value)
                    ->where(fn ($link) => $link->whereColumn('p.order_id', 'o.id')
                        ->orWhere(fn ($invoice) => $invoice->whereNull('p.order_id')->whereColumn('p.invoice_id', 'o.invoice_id'))))
                ->pluck('o.id');
        }
    }

    private function unposted(int $tenantId, int $vendorId, int $currencyId): Builder
    {
        return $this->forTenant($tenantId)->where('vendor_id', $vendorId)->where('currency_id', $currencyId)
            ->whereNull('posted_at');
    }

    public function statementOrderIds(int $tenantId, int $statementId): array
    {
        return DB::table('settlement_lines as line')->join('order_item_commissions as c', function ($join): void {
            $join->on('c.id', '=', 'line.source_id')->on('c.tenant_id', '=', 'line.tenant_id')
                ->on('c.vendor_id', '=', 'line.vendor_id')->on('c.currency_id', '=', 'line.currency_id');
        })->where('line.tenant_id', $tenantId)->where('line.settlement_id', $statementId)
            ->whereIn('line.source_type', ['sale', 'commission'])->distinct()->pluck('c.order_id')->map(intval(...))->all();
    }

    private function chargebacks(int $tenantId, int $orderId): Builder
    {
        return $this->approvedChargebacks($tenantId)->where('order_id', $orderId);
    }

    public function chargebackGroups(int $tenantId, array $orderIds): iterable
    {
        foreach (array_chunk($orderIds, 250) as $ids) {
            yield from $this->approvedChargebacks($tenantId)->whereIn('order_id', $ids)->get()->groupBy('order_id');
        }
    }

    private function approvedChargebacks(int $tenantId): Builder
    {
        return $this->forTenant($tenantId)->whereIn('kind', [Kind::CHARGEBACK->value, Kind::CHARGEBACK_REVERSAL->value, Kind::SECOND_CHARGEBACK->value])
            ->where('approved', 1);
    }

    public function postedRefundAmounts(SettlementPaymentEvidence $entry): iterable
    {
        return DB::table('settlement_lines as line')->where('line.tenant_id', $entry->tenant_id)->where('line.vendor_id', $entry->vendor_id)
            ->where('line.currency_id', $entry->currency_id)->where(function (QueryBuilder $lines) use ($entry): void {
                $lines->where(fn (QueryBuilder $items) => $items->where('line.source_type', 'refund')
                    ->whereIn('line.source_id', DB::table('refund_items')->select('id')->where('refund_id', $entry->refund_id)))
                    ->orWhere(fn (QueryBuilder $shipping) => $shipping->where('line.source_type', 'refund_shipping')
                        ->where('line.source_id', $entry->refund_id));
            })->pluck('line.amount');
    }

    public function listForTenant(int $tenantId, array $filters, int $perPage): LengthAwarePaginator
    {
        return $this->forTenant($tenantId)->with('currency:id,code')
            ->when(isset($filters['order_id']), fn ($query) => $query->where('order_id', $filters['order_id']))
            ->when(isset($filters['kind']), fn ($query) => $query->where('kind', $filters['kind']))
            ->when($filters['pending'] ?? false, fn ($query) => $query->whereNull('reviewed_at'))
            ->orderByDesc('id')->paginate($perPage);
    }

    public function byReference(int $tenantId, string $reference): ?SettlementPaymentEvidence
    {
        return $this->forTenant($tenantId)->with('currency:id,code')->where('reference', $reference)->first();
    }

    public function decisionExists(int $tenantId, string $key): bool
    {
        return $this->forTenant($tenantId)->where('decision_key', $key)->exists();
    }

    public function lockForReview(int $tenantId, int $id): SettlementPaymentEvidence
    {
        return $this->forTenant($tenantId)->with('currency:id,code')->whereKey($id)->lockForUpdate()->firstOrFail();
    }

    public function persist(SettlementPaymentEvidence $entry): SettlementPaymentEvidence
    {
        $entry->save();

        return $entry->loadMissing('currency:id,code');
    }

    private function chargebackCase(SettlementPaymentEvidence $row): Builder
    {
        return $this->chargebacks((int) $row->tenant_id, (int) $row->order_id)
            ->where('payment_id', $row->payment_id)->where('case_reference', $row->case_reference);
    }

    public function originalChargeback(SettlementPaymentEvidence $row, array $debitKinds): ?SettlementPaymentEvidence
    {
        return $this->chargebackCase($row)->whereKey($row->reverses_id)->whereIn('kind', $debitKinds)->first();
    }

    public function reversedAmounts(SettlementPaymentEvidence $row, ?string $through): iterable
    {
        return $this->chargebackCase($row)->where('reverses_id', $row->reverses_id)
            ->where('kind', Kind::CHARGEBACK_REVERSAL->value)
            ->when($through !== null, fn ($query) => $query->where('effective_at', '<=', $through))
            ->pluck('amount');
    }

    public function chargebackEffects(int $tenantId, int $orderId): iterable
    {
        return $this->chargebacks($tenantId, $orderId)->pluck('seller_effect');
    }

    public function sellerHasCustody(SettlementPaymentEvidence $row): bool
    {
        return $this->forTenant((int) $row->tenant_id)->where('payment_id', $row->payment_id)
            ->where('order_id', $row->order_id)->where('kind', Kind::SELLER_COD->value)
            ->where('approved', 1)->exists();
    }

    public function originalPaymentRefund(SettlementPaymentEvidence $row): ?object
    {
        return $this->orderRefunds((int) $row->tenant_id, (int) $row->order_id)->where('id', $row->refund_id)
            ->where('status', RefundStatus::SUCCEEDED->value)->where('payment_id', $row->payment_id)
            ->where('currency_id', $row->currency_id)->where('destination', RefundDestination::ORIGINAL_PAYMENT->value)
            ->first();
    }

    public function custodyDecision(int $tenantId, int $orderId): ?SettlementPaymentEvidence
    {
        return $this->forTenant($tenantId)->where('decision_key', 'cod:'.$orderId)->where('approved', 1)->first();
    }

    public function firstUnprovenRefund(int $tenantId, int $orderId, array $refundIds, ?string $cutoff): ?int
    {
        foreach (array_chunk($refundIds, 200) as $ids) {
            $refunds = $this->orderRefunds($tenantId, $orderId)->where('destination', RefundDestination::ORIGINAL_PAYMENT->value)
                ->whereIn('id', $ids)->pluck('id');
            if ($refunds->isEmpty()) {
                continue;
            }

            // Batch the decisions for the same order and ledger cutoff, including shipping-only refunds.
            $decisions = $this->forTenant($tenantId)->where('order_id', $orderId)->where('approved', 1)
                ->whereIn('decision_key', $refunds->map(fn ($id) => 'refund:'.$id))
                ->when($cutoff !== null, fn ($query) => $query->where('ledger_effective_at', '<', $cutoff))
                ->pluck('decision_key')->flip();
            foreach ($refunds as $id) {
                if (! $decisions->has('refund:'.$id)) {
                    return (int) $id;
                }
            }
        }

        return null;
    }

    public function pendingDebitEffects(int $tenantId, int $vendorId, int $currencyId): iterable
    {
        return $this->unposted($tenantId, $vendorId, $currencyId)->where('seller_effect', '<', 0)
            ->where(fn ($query) => $query->whereNull('approved')->orWhere('approved', 1))->pluck('seller_effect');
    }

    public function approvedBefore(int $tenantId, int $vendorId, int $currencyId, string $cutoff): iterable
    {
        return $this->unposted($tenantId, $vendorId, $currencyId)->where('approved', 1)
            ->where('ledger_effective_at', '<', $cutoff)->lazyById();
    }

    public function markPosted(int $tenantId, int $id): bool
    {
        return $this->forTenant($tenantId)->whereKey($id)->whereNull('posted_at')
            ->where('approved', 1)->update(['posted_at' => now('UTC')]) === 1;
    }

    public function wasPosted(int $tenantId, int $id): bool
    {
        return $this->forTenant($tenantId)->whereKey($id)->where('approved', 1)->whereNotNull('posted_at')->exists();
    }
}
