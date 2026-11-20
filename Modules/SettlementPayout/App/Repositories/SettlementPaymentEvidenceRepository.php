<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Modules\Commission\App\Enums\CommissionStatus;
use Modules\Order\App\Enums\PaymentStatusCode;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\SettlementPayout\App\Enums\SettlementPaymentEvidenceKind as Kind;
use Modules\SettlementPayout\App\Models\SettlementPaymentEvidence;

final class SettlementPaymentEvidenceRepository
{
    public function forTenant(int $tenantId): Builder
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

    public function orderRefunds(int $tenantId, int $orderId): QueryBuilder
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

    public function unposted(int $tenantId, int $vendorId, int $currencyId): Builder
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

    public function chargebacks(int $tenantId, int $orderId): Builder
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
            ->where('line.currency_id', $entry->currency_id)->where('line.source_type', 'refund')
            ->whereIn('line.source_id', DB::table('refund_items')->select('id')->where('refund_id', $entry->refund_id))->pluck('line.amount');
    }
}
