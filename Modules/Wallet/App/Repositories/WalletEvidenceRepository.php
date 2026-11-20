<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Repositories;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Order\App\Contracts\PhysicalHandoffReadInterface;
use Modules\Wallet\App\Enums\WalletLedgerEntryType as Entry;
use Modules\Wallet\App\Enums\WalletReconciliationCaseType as Finding;
use Modules\Wallet\App\Models\WalletAccount;
use Modules\Wallet\App\Repositories\Concerns\TenantScopedRepository;
use Modules\Wallet\App\Support\Money;

/** Read immutable funding facts and the mutable projections while the account is locked. */
final class WalletEvidenceRepository extends TenantScopedRepository
{
    public function model(): string
    {
        return WalletAccount::class;
    }

    private function source(string $table, int $tenant): Builder
    {
        return DB::table($table)->where('tenant_id', $tenant);
    }

    public function discrepancies(WalletAccount $account): iterable
    {
        $tenant = (int) $account->tenant_id;
        $id = (int) $account->id;
        $currency = (int) $account->currency_id;
        $posted = '0.00';
        $entries = $this->source('wallet_ledger_entries', $tenant)->where('wallet_account_id', $id);
        foreach ((clone $entries)->lazyById(300) as $entry) {
            $type = Entry::tryFrom((int) $entry->entry_type);
            $after = $type?->isCredit() ? Money::add($posted, $entry->amount) : Money::sub($posted, $entry->amount);
            if ($type === null || $currency !== (int) $entry->currency_id || Money::ne($posted, $entry->balance_before)
                || Money::ne($after, $entry->balance_after) || Money::lt($after, '0.00')) {
                yield [Finding::BALANCE_DRIFT, "entry:{$entry->id}", $after, $entry->balance_after, ['ledger_entry_id' => $entry->id]];
            }
            $posted = $after;
            $valid = match ($type) {
                Entry::CHECKOUT_DEBIT => $entry->source_type === 'order' && $this->source('order_wallet_payments', $tenant)
                    ->where('wallet_account_id', $id)->where('currency_id', $currency)->where('order_id', $entry->source_id)
                    ->where('status', 2)->where('capture_ledger_entry_id', $entry->id)->where('captured_amount', $entry->amount)->exists(),
                Entry::MANUAL_CREDIT, Entry::MANUAL_DEBIT => $entry->source_type === 'wallet_adjustment_request'
                    && $this->source('wallet_adjustment_requests', $tenant)->where('id', $entry->source_id)->where('wallet_account_id', $id)
                        ->where('status', 3)->where('direction', $type->isCredit() ? 1 : 2)->where('currency_id', $currency)
                        ->where('ledger_entry_id', $entry->id)->where('amount', $entry->amount)->exists(),
                Entry::REFUND_CREDIT, Entry::REFUND_RESTORATION_CREDIT => $entry->source_type === 'refund'
                    && $this->refunds($account)->where('refunds.id', $entry->source_id)->where('refunds.status', 3)->exists(),
                Entry::REVERSAL_CREDIT, Entry::REVERSAL_DEBIT => (clone $entries)->where('id', $entry->reversal_of_entry_id)
                    ->where('amount', $entry->amount)->where('currency_id', $currency)
                    ->whereIntegerInRaw('entry_type', $type->isDebit() ? Entry::creditValues() : array_diff(Entry::getValues(), Entry::creditValues()))->exists(),
                default => true,
            };
            if (! $valid) {
                yield [Finding::SOURCE_MISMATCH, "entry:{$entry->id}", null, null, ['ledger_entry_id' => $entry->id, 'reason' => 'posting_source_mismatch']];
            }
        }
        if (Money::ne($posted, (string) $account->balance)) {
            yield [Finding::BALANCE_DRIFT, '', $posted, $account->balance, ['ledger_sum' => $posted]];
        }
        $holds = $this->source('wallet_holds', $tenant)->where('wallet_account_id', $id);
        $held = Money::normalize((string) (clone $holds)->where('status', 1)->sum('amount'));
        if (Money::ne($held, (string) $account->held_balance) || Money::gt($held, $posted)) {
            yield [Finding::HELD_BALANCE_DRIFT, '', $held, $account->held_balance, ['hold_sum' => $held,'posted' => $posted]];
        }
        foreach ((clone $holds)->where('status', 1)->where('expires_at', '<=', now())->lazyById() as $hold) {
            $retained = $hold->order_id && app(PhysicalHandoffReadInterface::class)->hasForOrder($tenant, (int) $hold->order_id);
            yield [$retained ? Finding::RETAINED_HOLD : Finding::STALE_HOLD, "hold:{$hold->id}", '0.00', $hold->amount,
                ['hold_id' => $hold->id, 'order_id' => $hold->order_id, 'physical_handoff' => (bool) $retained]];
        }
        foreach ((clone $holds)->where('status', 1)->whereNull('order_id')->whereNotNull('cart_id')
            ->groupBy('cart_id')->havingRaw('COUNT(*) > 1')->pluck('cart_id') as $cart) {
            yield [Finding::HELD_BALANCE_DRIFT, "cart:$cart", null, null, ['cart_id' => $cart,'reason' => 'duplicate_active_hold']];
        }
        $payments = $this->source('order_wallet_payments', $tenant)->where('wallet_account_id', $id);
        foreach ((clone $payments)->lazyById() as $payment) {
            $order = $this->source('orders', $tenant)->where('id', $payment->order_id)->first();
            $hold = (clone $holds)->where('id', $payment->wallet_hold_id)->first();
            $captured = (int) $payment->status === 2;
            $valid = $order && $hold && (int) $hold->order_id === (int) $order->id
                && (int) $order->user_id === (int) $account->user_id && (int) $payment->user_id === (int) $account->user_id
                && (int) $order->currency_id === $currency && (int) $hold->currency_id === $currency && (int) $payment->currency_id === $currency
                && Money::eq($order->wallet_total, $payment->wallet_amount) && Money::eq($hold->amount, $payment->wallet_amount)
                && match ((int) $payment->status) {
                    1 => (int) $hold->status === 1,
                    2 => (int) $hold->status === 2 && $payment->capture_ledger_entry_id !== null
                        && (int) $hold->captured_ledger_entry_id === (int) $payment->capture_ledger_entry_id
                        && Money::eq($payment->wallet_amount, $payment->captured_amount)
                        && (clone $entries)->where('id', $payment->capture_ledger_entry_id)->where('source_type','order')
                            ->where('source_id', $order->id)->where('currency_id',$currency)->where('entry_type', Entry::CHECKOUT_DEBIT->value)
                            ->where('amount', $payment->captured_amount)->exists(),
                    3 => in_array((int) $hold->status, [3,4], true),
                    default => false,
                };
            if (! $valid) {
                yield [Finding::CAPTURE_MISMATCH, "payment:{$payment->id}", null, null, ['order_id' => $payment->order_id,'order_wallet_payment_id' => $payment->id]];
            }
            if (! $captured) {
                continue;
            }
            $allocated = (string) ($payment->shipping_allocated_amount ?? '0.00');
            $restored = (string) ($payment->shipping_restored_amount ?? '0.00');
            foreach ($this->source('order_wallet_payment_allocations', $tenant)->where('order_wallet_payment_id', $payment->id)->lazyById() as $line) {
                $allocated = Money::add($allocated, $line->allocated_amount);
                $restored = Money::add($restored, $line->restored_amount);
                $validLine = $this->source('order_items', $tenant)->where('id', $line->order_item_id)
                    ->where('order_id', $payment->order_id)->where('vendor_id', $line->vendor_id)->exists();
                if (! $validLine || Money::gt($line->restored_amount, $line->allocated_amount)) {
                    yield [Finding::ORDER_ALLOCATION_MISMATCH, "allocation:{$line->id}", null, null, ['allocation_id' => $line->id]];
                }
            }
            if (Money::ne($allocated, $payment->captured_amount) || Money::ne($restored, $payment->restored_amount)) {
                yield [Finding::ORDER_ALLOCATION_MISMATCH, "payment:{$payment->id}", $payment->captured_amount, $allocated,
                    ['order_id' => $payment->order_id, 'restored_sum' => $restored, 'restored_amount' => $payment->restored_amount]];
            }
        }
        foreach ($this->source('orders', $tenant)->where('user_id', $account->user_id)->where('currency_id', $currency)
            ->where('wallet_total','>',0)->lazyById() as $order) {
            $tender = (clone $payments)->where('order_id', $order->id)->first();
            $intentMismatch = $this->source('payment_intent_order_allocations', $tenant)->where('order_id', $order->id)
                ->where(fn ($q) => $q->where('wallet_amount','<>',$order->wallet_total)->orWhere('currency_id','<>',$currency))->exists();
            if (! $tender || $intentMismatch || (($order->internal_tenders_committed_at || $order->settlement_completed_at) && (int) $tender->status !== 2)) {
                yield [Finding::CAPTURE_MISMATCH, "order:{$order->id}", $order->wallet_total, $tender?->captured_amount,
                    ['order_id' => $order->id, 'reason' => 'order_tender_evidence']];
            }
        }
        foreach ($this->source('wallet_adjustment_requests', $tenant)->where('wallet_account_id',$id)->where('status',3)->lazyById() as $adjustment) {
            if (! (clone $entries)->where('id',$adjustment->ledger_entry_id)->where('source_type','wallet_adjustment_request')
                ->where('source_id',$adjustment->id)->where('amount',$adjustment->amount)->where('currency_id',$currency)
                ->where('entry_type', (int) $adjustment->direction === 1 ? Entry::MANUAL_CREDIT->value : Entry::MANUAL_DEBIT->value)->exists()) {
                yield [Finding::SOURCE_MISMATCH, "adjustment:{$adjustment->id}", null, null, ['adjustment_id' => $adjustment->id]];
            }
        }
        foreach ($this->refunds($account)->where('refunds.status',3)->select('refunds.*')->lazyById(200,'refunds.id','id') as $refund) {
            $credits = (clone $entries)->where('source_type','refund')->where('source_id',$refund->id);
            $total = (string) (clone $credits)->whereIn('entry_type',[1,2])->sum('amount');
            $rail = (int) $refund->funding_rail;
            $walletDestination = (int) $refund->destination === 2;
            $expected = ($walletDestination || $rail === 2) ? (string) $refund->amount : '0.00';
            $legacyOriginal = $refund->funding_rail === null && ! $walletDestination;
            $wrongType = $rail > 0 && (clone $credits)->whereIn('entry_type',[1,2])
                ->where('entry_type','<>',$rail === 2 ? 2 : 1)->exists();
            if ($wrongType || ($legacyOriginal ? Money::gt($total, $refund->amount) : Money::ne($total, $expected))) {
                yield [Finding::REFUND_RESTORATION_MISMATCH, "refund:{$refund->id}", $expected, $total,
                    ['refund_id' => $refund->id, 'order_id' => $refund->order_id, 'funding_rail' => $refund->funding_rail]];
            }
        }
    }

    private function refunds(WalletAccount $account): Builder
    {
        return DB::table('refunds')->join('orders', 'orders.id', '=', 'refunds.order_id')
            ->where('orders.tenant_id', $account->tenant_id)->where('refunds.tenant_id', $account->tenant_id)
            ->where('orders.user_id', $account->user_id)->where('orders.currency_id', $account->currency_id)
            ->where('refunds.currency_id', $account->currency_id);
    }
}
