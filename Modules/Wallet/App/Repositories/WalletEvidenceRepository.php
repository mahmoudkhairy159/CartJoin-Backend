<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Repositories;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Order\App\Contracts\PaidOrderItemBasisInterface;
use Modules\Order\App\Contracts\PhysicalHandoffReadInterface;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Wallet\App\Contracts\WalletEvidenceRepositoryInterface;
use Modules\Wallet\App\Contracts\WalletOrderAllocationServiceInterface;
use Modules\Wallet\App\Enums\WalletLedgerEntryType as Entry;
use Modules\Wallet\App\Enums\WalletReconciliationCaseType as Finding;
use Modules\Wallet\App\Exceptions\WalletException;
use Modules\Wallet\App\Models\WalletAccount;
use Modules\Wallet\App\Repositories\Concerns\TenantScopedRepository;
use Modules\Wallet\App\Support\Money;

/** Read immutable funding facts and the mutable projections while the account is locked. */
final class WalletEvidenceRepository extends TenantScopedRepository implements WalletEvidenceRepositoryInterface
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
        $tenantId = (int) $account->tenant_id;
        $hasStoreCustomer = DB::table('users')->where('id', $account->user_id)
            ->where(fn (Builder $user) => $user->where('tenant_id', $tenantId)
                ->orWhereExists($this->source('tenant_customers', $tenantId)->whereColumn('user_id', 'users.id')))
            ->exists();
        if (! $hasStoreCustomer) {
            yield [Finding::TENANT_CURRENCY_MISMATCH, 'owner', null, null, ['reason' => 'missing_scoped_customer']];
        }
        yield from $this->ledgerAndHolds($account);
        yield from $this->tenders($account);
        yield from $this->adjustmentsAndRewards($account);
        yield from $this->refundEffects($account);
        yield from $this->refundSources($account);
    }

    private function ledgerAndHolds(WalletAccount $account): iterable
    {
        $tenant = (int) $account->tenant_id;
        $id = (int) $account->id;
        $currency = (int) $account->currency_id;
        $entries = $this->source('wallet_ledger_entries', $tenant)->where('wallet_account_id', $id);
        $posted = '0.00';
        foreach ((clone $entries)->lazyById(300) as $entry) {
            $type = Entry::tryFrom((int) $entry->entry_type);
            $after = $type?->isCredit() ? Money::add($posted, (string) $entry->amount) : Money::sub($posted, (string) $entry->amount);
            if ($type === null || ! Money::isValidPositiveAmount((string) $entry->amount) || $currency !== (int) $entry->currency_id || Money::ne($posted, (string) $entry->balance_before)
                || Money::ne($after, (string) $entry->balance_after) || Money::lt($after, '0.00')) {
                yield [Finding::BALANCE_DRIFT, "entry:{$entry->id}", $after, $entry->balance_after, ['ledger_entry_id' => $entry->id]];
            }
            $posted = $after;
            $valid = match ($type) {
                Entry::CHECKOUT_DEBIT => $entry->source_type === 'order' && $this->source('order_wallet_payments', $tenant)
                    ->where('wallet_account_id', $id)->where('currency_id', $currency)->where('order_id', $entry->source_id)
                    ->where('status', 2)->where('capture_ledger_entry_id', $entry->id)->where('captured_amount', $entry->amount)->exists(),
                Entry::MANUAL_CREDIT, Entry::MANUAL_DEBIT => $entry->source_type === 'wallet_adjustment_request'
                    && ($this->source('wallet_adjustment_requests', $tenant)->where('id', $entry->source_id)->where('wallet_account_id', $id)
                        ->where('status', 3)->where('direction', $type->isCredit() ? 1 : 2)->where('currency_id', $currency)
                        ->where('ledger_entry_id', $entry->id)->where('amount', $entry->amount)->exists()
                        || $this->manualDifference($account, (int) $entry->source_id) === '0.00'),
                Entry::REFUND_CREDIT, Entry::REFUND_RESTORATION_CREDIT => $entry->source_type === 'refund'
                    && $this->refunds($account)->where('refunds.id', $entry->source_id)->where('refunds.status', 3)->exists(),
                Entry::REVERSAL_CREDIT, Entry::REVERSAL_DEBIT => (clone $entries)->where('id', $entry->reversal_of_entry_id)
                    ->where('amount', $entry->amount)->where('currency_id', $currency)
                    ->whereIntegerInRaw('entry_type', $type->isDebit() ? Entry::creditValues() : array_diff(Entry::getValues(), Entry::creditValues()))->exists(),
                Entry::CASHBACK_CREDIT, Entry::CASHBACK_REVERSAL_DEBIT => $entry->source_type === 'wallet_cashback_grant'
                    && $this->source('wallet_cashback_grants', $tenant)->where('id', $entry->source_id)
                        ->where('user_id', $account->user_id)->where('currency_id', $currency)->exists(),
                default => true,
            };
            if (in_array($type, [Entry::REFUND_CREDIT, Entry::REFUND_RESTORATION_CREDIT, Entry::CASHBACK_CREDIT, Entry::CASHBACK_REVERSAL_DEBIT], true)
                && (clone $entries)->where('reversal_of_entry_id', $entry->id)->exists()) {
                $valid = false;
            }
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
            yield [Finding::HELD_BALANCE_DRIFT, '', $held, $account->held_balance, ['hold_sum' => $held, 'posted' => $posted]];
        }
        foreach ((clone $holds)->lazyById() as $hold) {
            $valid = $currency === (int) $hold->currency_id && Money::isValidPositiveAmount((string) $hold->amount);
            if ($hold->order_id) {
                $valid = $valid && $this->source('orders', $tenant)->where('id', $hold->order_id)->where('user_id', $account->user_id)
                    ->where('currency_id', $currency)->exists() && $this->source('order_wallet_payments', $tenant)
                    ->where('wallet_hold_id', $hold->id)->where('order_id', $hold->order_id)->where('wallet_account_id', $id)->exists();
            }
            if (! $valid) {
                yield [Finding::SOURCE_MISMATCH, 'hold:'.$hold->id, null, null, ['hold_id' => $hold->id, 'reason' => 'hold_source_mismatch']];
            }
        }
        foreach ((clone $holds)->where('status', 1)->where('expires_at', '<=', now())->lazyById() as $hold) {
            $retained = $hold->order_id && app(PhysicalHandoffReadInterface::class)->hasForOrder($tenant, (int) $hold->order_id);
            yield [$retained ? Finding::RETAINED_HOLD : Finding::STALE_HOLD, "hold:{$hold->id}", '0.00', $hold->amount,
                ['hold_id' => $hold->id, 'order_id' => $hold->order_id, 'physical_handoff' => (bool) $retained]];
        }
        foreach ((clone $holds)->where('status', 1)->whereNull('order_id')->whereNotNull('cart_id')
            ->groupBy('cart_id')->havingRaw('COUNT(*) > 1')->pluck('cart_id') as $cart) {
            yield [Finding::HELD_BALANCE_DRIFT, "cart:$cart", null, null, ['cart_id' => $cart, 'reason' => 'duplicate_active_hold']];
        }
    }

    private function tenders(WalletAccount $account): iterable
    {
        $tenant = (int) $account->tenant_id;
        $id = (int) $account->id;
        $currency = (int) $account->currency_id;
        $entries = $this->source('wallet_ledger_entries', $tenant)->where('wallet_account_id', $id);
        $holds = $this->source('wallet_holds', $tenant)->where('wallet_account_id', $id);
        $payments = $this->source('order_wallet_payments', $tenant)->where('wallet_account_id', $id);
        foreach ((clone $payments)->lazyById() as $payment) {
            $order = $this->source('orders', $tenant)->where('id', $payment->order_id)->first();
            $hold = (clone $holds)->where('id', $payment->wallet_hold_id)->first();
            $captured = (int) $payment->status === 2;
            $valid = $order && $hold && (int) $hold->order_id === (int) $order->id
                && (int) $order->user_id === (int) $account->user_id && (int) $payment->user_id === (int) $account->user_id
                && (int) $order->currency_id === $currency && (int) $hold->currency_id === $currency && (int) $payment->currency_id === $currency
                && Money::eq((string) $order->wallet_total, (string) $payment->wallet_amount) && Money::eq((string) $hold->amount, (string) $payment->wallet_amount)
                && match ((int) $payment->status) {
                    1 => (int) $hold->status === 1,
                    2 => (int) $hold->status === 2 && $payment->capture_ledger_entry_id !== null
                        && ! (clone $entries)->where('reversal_of_entry_id', $payment->capture_ledger_entry_id)->exists()
                        && (int) $hold->captured_ledger_entry_id === (int) $payment->capture_ledger_entry_id
                        && Money::eq((string) $payment->wallet_amount, (string) $payment->captured_amount)
                        && (clone $entries)->where('id', $payment->capture_ledger_entry_id)->where('source_type', 'order')
                            ->where('source_id', $order->id)->where('currency_id', $currency)->where('entry_type', Entry::CHECKOUT_DEBIT->value)
                            ->where('amount', $payment->captured_amount)->exists(),
                    3 => in_array((int) $hold->status, [3, 4], true),
                    default => false,
                };
            if (! $valid) {
                yield [Finding::CAPTURE_MISMATCH, "payment:{$payment->id}", null, null, ['order_id' => $payment->order_id, 'order_wallet_payment_id' => $payment->id]];
            }
            if (! $captured) {
                continue;
            }
            $actualShares = [];
            if (Money::gt((string) $payment->shipping_allocated_amount, '0')) {
                $actualShares['shipping'] = Money::normalize((string) $payment->shipping_allocated_amount);
            }
            $allocated = (string) ($payment->shipping_allocated_amount ?? '0.00');
            $restored = (string) ($payment->shipping_restored_amount ?? '0.00');
            foreach ($this->source('order_wallet_payment_allocations', $tenant)->where('order_wallet_payment_id', $payment->id)->lazyById() as $line) {
                $actualShares[$line->order_item_id] = Money::normalize((string) $line->allocated_amount);
                $allocated = Money::add($allocated, (string) $line->allocated_amount);
                $restored = Money::add($restored, (string) $line->restored_amount);
                $validLine = $this->source('order_items', $tenant)->where('id', $line->order_item_id)
                    ->where('order_id', $payment->order_id)->where('vendor_id', $line->vendor_id)->exists();
                if ((int) $payment->wallet_allocation_version >= 2) {
                    $trace = $this->source('wallet_refund_effects', $tenant)->where('wallet_account_id', $id)
                        ->where('order_wallet_payment_id', $payment->id)->where('order_item_id', $line->order_item_id)->sum('amount');
                    $validLine = $validLine && Money::eq((string) $trace, (string) $line->restored_amount);
                }
                if (! $validLine || Money::gt((string) $line->restored_amount, (string) $line->allocated_amount)) {
                    yield [Finding::ORDER_ALLOCATION_MISMATCH, "allocation:{$line->id}", null, null, ['allocation_id' => $line->id]];
                }
            }
            if ((int) $payment->wallet_allocation_version >= 2) {
                $expectedShares = $this->expectedShares($tenant, $payment);
                ksort($actualShares);
                if ($expectedShares !== $actualShares) {
                    yield [Finding::ORDER_ALLOCATION_MISMATCH, 'purchase:'.$payment->id, null, null,
                        ['order_id' => $payment->order_id, 'expected_components' => $expectedShares, 'allocated_components' => $actualShares]];
                }
                $shipping = (string) $this->source('wallet_refund_effects', $tenant)->where('wallet_account_id', $id)
                    ->where('order_wallet_payment_id', $payment->id)->where('component_key', 'shipping')->sum('amount');
                if (Money::ne($shipping, (string) $payment->shipping_restored_amount) || Money::gt($shipping, (string) $payment->shipping_allocated_amount)) {
                    yield [Finding::ORDER_ALLOCATION_MISMATCH, 'shipping:'.$payment->id, $payment->shipping_restored_amount, $shipping, ['order_id' => $payment->order_id]];
                }
            }
            if (Money::ne($allocated, (string) $payment->captured_amount) || Money::ne($restored, (string) $payment->restored_amount)) {
                yield [Finding::ORDER_ALLOCATION_MISMATCH, "payment:{$payment->id}", $payment->captured_amount, $allocated,
                    ['order_id' => $payment->order_id, 'restored_sum' => $restored, 'restored_amount' => $payment->restored_amount]];
            }
        }
        foreach ($this->source('orders', $tenant)->where('user_id', $account->user_id)->where('currency_id', $currency)
            ->where('wallet_total', '>', 0)->lazyById() as $order) {
            $tender = (clone $payments)->where('order_id', $order->id)->first();
            $intentMismatch = DB::table('payment_intent_order_allocations as a')->leftJoin('payment_intents as i', function ($join) {
                $join->on('i.id', '=', 'a.payment_intent_id')->on('i.tenant_id', '=', 'a.tenant_id');
            })->where('a.tenant_id', $tenant)->where('a.order_id', $order->id)
                ->where(function ($q) use ($order, $currency) {
                    $q->whereNull('i.id')->orWhere('a.wallet_amount', '<>', $order->wallet_total)->orWhere('a.currency_id', '<>', $currency)
                        ->orWhere('i.currency_id', '<>', $currency)->orWhere('a.gift_card_amount', '<>', $order->gift_card_total ?? 0)
                        ->when($order->external_payment_due !== null, fn ($q) => $q->orWhere('a.external_amount', '<>', $order->external_payment_due))
                        ->when($order->invoice_id !== null, fn ($q) => $q->orWhereNull('i.invoice_id')->orWhere('i.invoice_id', '<>', $order->invoice_id));
                })->exists();
            $missingAllocation = $order->invoice_id && (int) $order->status !== 6 && DB::table('payments as p')->where('p.tenant_id', $tenant)
                ->where('p.invoice_id', $order->invoice_id)->where('p.metadata->has_order_allocations', true)
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('payment_intent_order_allocations as a')
                    ->where('a.tenant_id', $tenant)->where('a.order_id', $order->id)->whereColumn('a.payment_intent_id', 'p.payment_intent_id'))->exists();
            $captureDue = $order->internal_tenders_committed_at || $order->settlement_completed_at || in_array((int) $order->payment_status, [4, 6, 7], true);
            if (! $tender || $intentMismatch || $missingAllocation || ($captureDue && (int) $tender->status !== 2)) {
                yield [Finding::CAPTURE_MISMATCH, "order:{$order->id}", $order->wallet_total, $tender?->captured_amount,
                    ['order_id' => $order->id, 'reason' => 'order_tender_evidence']];
            }
        }
    }

    private function expectedShares(int $tenant, object $payment): ?array
    {
        try {
            $basis = app(PaidOrderItemBasisInterface::class)->forOrder($tenant, (int) $payment->order_id);
            $rows = [];
            foreach ($basis->items as $item) {
                if (Money::gt($item->paidGross, '0')) {
                    $rows[] = ['order_item_id' => $item->orderItemId, 'line_amount' => $item->paidGross];
                }
            }
            if (Money::gt($basis->paidShipping, '0')) {
                $rows[] = ['component' => 'shipping', 'line_amount' => $basis->paidShipping];
            }
            $shares = app(WalletOrderAllocationServiceInterface::class)->calculateShares((string) $payment->captured_amount, $rows);
            $expected = [];
            foreach ($shares as $i => $amount) {
                if (Money::gt($amount, '0')) {
                    $expected[$rows[$i]['order_item_id'] ?? 'shipping'] = $amount;
                }
            }
            ksort($expected);

            return $expected;
        } catch (\DomainException|ModelNotFoundException|WalletException) {
            return null;
        }
    }

    private function adjustmentsAndRewards(WalletAccount $account): iterable
    {
        $tenant = (int) $account->tenant_id;
        $id = (int) $account->id;
        $currency = (int) $account->currency_id;
        $entries = $this->source('wallet_ledger_entries', $tenant)->where('wallet_account_id', $id);
        foreach ($this->source('wallet_adjustment_requests', $tenant)->where('wallet_account_id', $id)->where('status', 3)->lazyById() as $adjustment) {
            if (! (clone $entries)->where('id', $adjustment->ledger_entry_id)->where('source_type', 'wallet_adjustment_request')
                ->where('source_id', $adjustment->id)->where('amount', $adjustment->amount)->where('currency_id', $currency)
                ->where('entry_type', (int) $adjustment->direction === 1 ? Entry::MANUAL_CREDIT->value : Entry::MANUAL_DEBIT->value)->exists()
                && $this->manualDifference($account, (int) $adjustment->id) !== '0.00') {
                yield [Finding::SOURCE_MISMATCH, "adjustment:{$adjustment->id}", null, null, ['adjustment_id' => $adjustment->id]];
            }
        }
        foreach ($this->source('wallet_cashback_grants', $tenant)->where('user_id', $account->user_id)->where('currency_id', $currency)->lazyById() as $grant) {
            $postings = (clone $entries)->where('source_type', 'wallet_cashback_grant')->where('source_id', $grant->id);
            $earned = (string) (clone $postings)->where('entry_type', Entry::CASHBACK_CREDIT->value)->sum('amount');
            $recovered = (string) (clone $postings)->where('entry_type', Entry::CASHBACK_REVERSAL_DEBIT->value)->sum('amount');
            $net = Money::sub($earned, $recovered);
            $orderMatches = $this->source('orders', $tenant)->where('id', $grant->order_id)->where('user_id', $account->user_id)->where('currency_id', $currency)->exists();
            if (! $orderMatches || Money::ne($net, (string) $grant->posted_amount)
                || ((int) $grant->status === 2 && Money::ne($net, (string) $grant->expected_amount))) {
                yield [Finding::SOURCE_MISMATCH, 'grant:'.$grant->id, $grant->posted_amount, $net, ['order_id' => $grant->order_id, 'grant_id' => $grant->id]];
            }
        }
    }

    private function refundEffects(WalletAccount $account): iterable
    {
        $tenant = (int) $account->tenant_id;
        $id = (int) $account->id;
        $currency = (int) $account->currency_id;
        $entries = $this->source('wallet_ledger_entries', $tenant)->where('wallet_account_id', $id);
        $payments = $this->source('order_wallet_payments', $tenant)->where('wallet_account_id', $id);
        $restorationCredits = (string) (clone $entries)->where('entry_type', Entry::REFUND_RESTORATION_CREDIT->value)->sum('amount');
        $restoredTenders = (string) (clone $payments)->sum('restored_amount');
        if (Money::ne($restorationCredits, $restoredTenders)) {
            yield [Finding::REFUND_RESTORATION_MISMATCH, '', $restoredTenders, $restorationCredits, ['reason' => 'restoration_total']];
        }
        $effects = $this->source('wallet_refund_effects', $tenant)->where('wallet_account_id', $id);
        foreach ((clone $effects)->lazyById() as $effect) {
            $credit = (clone $entries)->where('id', $effect->wallet_ledger_entry_id)->where('source_type', 'refund')
                ->where('source_id', $effect->refund_id)->where('currency_id', $currency)->first();
            $valid = $credit && $this->refunds($account)->where('refunds.id', $effect->refund_id)->where('refunds.status', 3)->exists();
            if ($effect->component_key === 'destination') {
                $valid = $valid && (int) $credit->entry_type === 1 && ! $effect->order_wallet_payment_id && ! $effect->order_item_id;
            } else {
                $payment = (clone $payments)->where('id', $effect->order_wallet_payment_id)->where('status', 2)->first();
                $valid = $valid && (int) $credit->entry_type === 2 && $payment &&
                    $this->refunds($account)->where('refunds.id', $effect->refund_id)->where('refunds.order_id', $payment->order_id)->exists();
                if ($effect->order_item_id) {
                    $valid = $valid && $effect->component_key === 'item:'.$effect->order_item_id
                        && DB::table('refund_items')->where('refund_id', $effect->refund_id)->where('order_item_id', $effect->order_item_id)->exists()
                        && $this->source('order_wallet_payment_allocations', $tenant)->where('order_wallet_payment_id', $payment->id)
                            ->where('order_item_id', $effect->order_item_id)->exists();
                } else {
                    $valid = $valid && $effect->component_key === 'shipping';
                }
            }
            if ($valid && $effect->component_key !== 'destination') {
                $refund = $this->source('refunds', $tenant)->where('id', $effect->refund_id)->first();
                if ($refund->funding_rail !== null) {
                    $authorized = $effect->order_item_id
                        ? DB::table('refund_items')->where('refund_id', $effect->refund_id)->where('order_item_id', $effect->order_item_id)->sum(DB::raw('amount + tax_amount'))
                        : $refund->shipping_amount;
                    $valid = Money::eq((string) $authorized, (string) $effect->amount);
                }
            }
            if (! $valid) {
                yield [Finding::SOURCE_MISMATCH, 'effect:'.$effect->id, null, null, ['effect_id' => $effect->id, 'refund_id' => $effect->refund_id]];
            }
        }
    }

    private function refundSources(WalletAccount $account): iterable
    {
        $tenant = (int) $account->tenant_id;
        $id = (int) $account->id;
        $currency = (int) $account->currency_id;
        $entries = $this->source('wallet_ledger_entries', $tenant)->where('wallet_account_id', $id);
        $effects = $this->source('wallet_refund_effects', $tenant)->where('wallet_account_id', $id);
        foreach (DB::table('refunds')->where('refunds.tenant_id', $tenant)->join('orders as o', 'o.id', '=', 'refunds.order_id')
            ->where('o.tenant_id', $tenant)->where('o.user_id', $account->user_id)->where('o.currency_id', $currency)
            ->whereColumn('refunds.currency_id', '<>', 'o.currency_id')->where('refunds.status', 3)
            ->where(fn ($q) => $q->where('refunds.destination', 2)->orWhere('refunds.funding_rail', 2)->orWhere('o.wallet_total', '>', 0))
            ->select('refunds.id')->lazyById(200, 'refunds.id', 'id') as $invalid) {
            yield [Finding::TENANT_CURRENCY_MISMATCH, 'refund:'.$invalid->id, null, null, ['refund_id' => $invalid->id]];
        }
        foreach ($this->refunds($account)->where('refunds.status', 3)->select('refunds.*')->lazyById(200, 'refunds.id', 'id') as $refund) {
            $credits = (clone $entries)->where('source_type', 'refund')->where('source_id', $refund->id);
            $total = (string) (clone $credits)->whereIn('entry_type', [1, 2])->sum('amount');
            $rail = (int) $refund->funding_rail;
            $walletDestination = (int) $refund->destination === 2;
            $expected = ($walletDestination || $rail === 2) ? (string) $refund->amount : '0.00';
            $legacyOriginal = $refund->funding_rail === null && ! $walletDestination;
            $wrongType = $rail > 0 && (clone $credits)->whereIn('entry_type', [1, 2])
                ->where('entry_type', '<>', $rail === 2 ? 2 : 1)->exists();
            foreach ((clone $credits)->whereIn('entry_type', [1, 2])->get() as $credit) {
                $parts = (clone $effects)->where('wallet_ledger_entry_id', $credit->id)->where('refund_id', $refund->id);
                if (($rail > 0 || $refund->wallet_ledger_public_id || (clone $parts)->exists()) &&
                    (Money::ne((string) $credit->amount, (string) $parts->sum('amount'))
                    || ($rail > 0 && $refund->wallet_ledger_public_id !== $credit->public_id))) {
                    yield [Finding::SOURCE_MISMATCH, 'receipt:'.$credit->id, null, null, ['refund_id' => $refund->id, 'ledger_entry_id' => $credit->id]];
                }
            }
            if ($refund->funding_rail === null) {
                $legacy = $this->legacyRestoration($account, $refund);
                $restoration = (string) (clone $credits)->where('entry_type', 2)->sum('amount');
                if ($legacy === null || Money::ne($restoration, $legacy)) {
                    yield [Finding::REFUND_RESTORATION_MISMATCH, 'restoration:'.$refund->id, $legacy, $restoration,
                        ['refund_id' => $refund->id, 'reason' => 'historical_line_entitlement']];
                }
                if ($legacyOriginal && $legacy !== null) {
                    $expected = $legacy;
                }
            }
            if ($wrongType || Money::ne($total, $expected)) {
                yield [Finding::REFUND_RESTORATION_MISMATCH, "refund:{$refund->id}", $expected, $total,
                    ['refund_id' => $refund->id, 'order_id' => $refund->order_id, 'funding_rail' => $refund->funding_rail]];
            }
        }
    }

    /** Signed amount owed on a terminal manual instruction with an unambiguous original posting. */
    public function manualDifference(WalletAccount $account, int $adjustmentId): ?string
    {
        $tenant = (int) $account->tenant_id;
        $adjustments = $this->source('wallet_adjustment_requests', $tenant)->where('wallet_account_id', $account->id)
            ->where('currency_id', $account->currency_id)->where('status', 3);
        $source = (clone $adjustments)->where('id', $adjustmentId)->first();
        if (! $source || str_starts_with($source->idempotency_key, 'case:')) {
            return null;
        }
        $entries = $this->source('wallet_ledger_entries', $tenant)->where('source_type', 'wallet_adjustment_request')->where('source_id', $adjustmentId)->get();
        if ($entries->count() !== 1 || ! in_array((int) $source->direction, [1, 2], true)) {
            return null;
        }
        $original = $entries->first();
        if ((int) $original->id !== (int) $source->ledger_entry_id || (int) $original->currency_id !== (int) $account->currency_id
            || (int) $original->wallet_account_id !== (int) $account->id || ! in_array((int) $original->entry_type, [4, 5], true)
            || $this->source('wallet_ledger_entries', $tenant)->where('reversal_of_entry_id', $original->id)->exists()) {
            return null;
        }
        $expected = (int) $source->direction === 1 ? (string) $source->amount : '-'.$source->amount;
        $posted = (int) $original->entry_type === 4 ? (string) $original->amount : '-'.$original->amount;
        $events = DB::table('wallet_reconciliation_case_events as e')->join('wallet_reconciliation_cases as c', 'c.id', '=', 'e.case_id')
            ->where('e.tenant_id', $tenant)->where('c.tenant_id', $tenant)->where('c.wallet_account_id', $account->id)
            ->where('c.deduplication_key', 'wallet:'.Finding::SOURCE_MISMATCH->value.':'.$tenant.':'.$account->id.':adjustment:'.$adjustmentId)
            ->where('e.action', 'compensation-request')->get(['e.request_key', 'e.evidence']);
        foreach ($events as $event) {
            $fix = (clone $adjustments)->where('idempotency_key', 'case:'.$event->request_key)
                ->where('public_id', json_decode($event->evidence, true)['adjustment_public_id'])->first();
            if (! $fix) {
                continue;
            }
            $entry = $this->source('wallet_ledger_entries', $tenant)->where('id', $fix->ledger_entry_id)
                ->where('source_type', 'wallet_adjustment_request')->where('source_id', $fix->id)->where('amount', $fix->amount)
                ->where('wallet_account_id', $account->id)->where('currency_id', $account->currency_id)
                ->where('entry_type', (int) $fix->direction === 1 ? 4 : 5)->first();
            if (! $entry || $this->source('wallet_ledger_entries', $tenant)->where('reversal_of_entry_id', $entry->id)->exists()) {
                return null;
            }
            $posted = (int) $fix->direction === 1 ? Money::add($posted, (string) $entry->amount) : Money::sub($posted, (string) $entry->amount);
        }

        return Money::sub($expected, $posted);
    }

    public function hasRefundReceipt(WalletAccount $account, int $order, int $id): bool
    {
        $refund = $this->refunds($account)->where('refunds.id', $id)->where('refunds.order_id', $order)->where('refunds.status', 3)
            ->select('refunds.*')->first();
        if (! $refund) {
            return false;
        }
        $expected = $refund->funding_rail === null && (int) $refund->destination !== 2
            ? $this->legacyRestoration($account, $refund) : (string) $refund->amount;
        if ($expected === null || ! Money::gt($expected, '0.00')) {
            return false;
        }
        $total = '0.00';
        foreach ($this->source('wallet_ledger_entries', (int) $account->tenant_id)->where('wallet_account_id', $account->id)
            ->where('currency_id', $account->currency_id)->where('source_type', 'refund')->where('source_id', $id)->whereIn('entry_type', [1, 2])->get() as $credit) {
            $parts = $this->source('wallet_refund_effects', (int) $account->tenant_id)->where('refund_id', $id)
                ->where('wallet_account_id', $account->id)->where('wallet_ledger_entry_id', $credit->id)->sum('amount');
            if (Money::ne((string) $parts, (string) $credit->amount)) {
                return false;
            }
            $total = Money::add($total, (string) $credit->amount);
        }

        return Money::eq($total, $expected);
    }

    /** Reconstruct each historical line's cumulative entitlement in settlement order. */
    private function legacyRestoration(WalletAccount $account, object $refund): ?string
    {
        $tenant = (int) $account->tenant_id;
        $payment = $this->source('order_wallet_payments', $tenant)->where('wallet_account_id', $account->id)
            ->where('order_id', $refund->order_id)->where('status', 2)->first();
        if (! $payment) {
            return '0.00';
        }
        $total = '0.00';
        $items = DB::table('refund_items')->where('refund_id', $refund->id)->get();
        foreach ($items as $item) {
            $line = $this->source('order_items', $tenant)->where('order_id', $refund->order_id)->where('id', $item->order_item_id)->first();
            if (! $line || ! Money::isValidPositiveAmount((string) $line->line_total)) {
                return null;
            }
            $allocation = $this->source('order_wallet_payment_allocations', $tenant)->where('order_wallet_payment_id', $payment->id)
                ->where('order_item_id', $item->order_item_id)->value('allocated_amount');
            if ($allocation === null) {
                continue;
            }
            $settled = $refund->settled_at ?? $refund->created_at;
            $before = (string) DB::table('refund_items as i')->join('refunds as r', 'r.id', '=', 'i.refund_id')
                ->where('r.tenant_id', $tenant)->where('r.order_id', $refund->order_id)->where('r.currency_id', $account->currency_id)
                ->where('r.status', 3)->whereNull('r.funding_rail')->where('i.order_item_id', $item->order_item_id)
                ->where(fn ($q) => $q->whereRaw('COALESCE(r.settled_at, r.created_at) < ?', [$settled])
                    ->orWhere(fn ($tie) => $tie->whereRaw('COALESCE(r.settled_at, r.created_at) = ?', [$settled])->where('r.id', '<', $refund->id)))
                ->sum(DB::raw('i.amount + i.tax_amount'));
            $after = Money::add($before, Money::add((string) $item->amount, (string) $item->tax_amount));
            if (Money::gt($after, (string) $line->line_total)) {
                return null;
            }
            $entitlement = fn (string $gross) => bcdiv(bcmul((string) $allocation, $gross, 4), (string) $line->line_total, 2);
            $total = Money::add($total, Money::sub($entitlement($after), $entitlement($before)));
        }

        return $total;
    }

    private function refunds(WalletAccount $account): Builder
    {
        return DB::table('refunds')->join('orders', 'orders.id', '=', 'refunds.order_id')
            ->where('orders.tenant_id', $account->tenant_id)->where('refunds.tenant_id', $account->tenant_id)
            ->where('orders.user_id', $account->user_id)->where('orders.currency_id', $account->currency_id)
            ->where('refunds.currency_id', $account->currency_id);
    }

    public function ordersWithoutAccount(int $tenant, int $cursor, int $limit): iterable
    {
        $orders = DB::table('orders')->where('orders.tenant_id', $tenant)
            ->where(function ($q) use ($tenant) {
                $q->where('orders.wallet_total', '>', 0)->orWhereExists(function ($r) use ($tenant) {
                    $r->selectRaw('1')->from('refunds')->whereColumn('refunds.order_id', 'orders.id')
                        ->where('refunds.tenant_id', $tenant)->where('refunds.status', 3)
                        ->where(fn ($f) => $f->where('refunds.destination', 2)->orWhere('refunds.funding_rail', 2));
                });
            })->whereNotExists(function ($q) use ($tenant) {
                $q->selectRaw('1')->from('wallet_accounts')->where('tenant_id', $tenant)
                    ->whereColumn('user_id', 'orders.user_id')->whereColumn('currency_id', 'orders.currency_id');
            });

        return $orders->where('orders.id', '>', $cursor)->where('orders.id', '<=', $limit)
            ->select('orders.id')->orderBy('orders.id')->limit(50)->get();
    }

    public function retainedHold(int $tenantId, int $accountId, string $publicId): object
    {
        return DB::table('wallet_holds')->where('tenant_id', $tenantId)->where('wallet_account_id', $accountId)
            ->where('public_id', $publicId)->firstOrFail();
    }

    public function orderAccountId(int $tenant, int $orderId): ?int
    {
        $accountId = DB::table('orders as o')->join('wallet_accounts as a', function ($join) {
            $join->on('a.user_id', '=', 'o.user_id')->on('a.currency_id', '=', 'o.currency_id')->on('a.tenant_id', '=', 'o.tenant_id');
        })->where('o.tenant_id', $tenant)->where('o.id', $orderId)->value('a.id');

        return $accountId === null ? null : (int) $accountId;
    }

    public function cashbackRecovered(WalletAccount $account, int $order, int $grant): bool
    {
        return DB::table('wallet_cashback_grants')->where('tenant_id', $account->tenant_id)->where('id', $grant)
            ->where('user_id', $account->user_id)->where('currency_id', $account->currency_id)
            ->where('order_id', $order)->where('status', 2)->whereColumn('expected_amount', 'posted_amount')->exists();
    }

    public function tenderRecovered(WalletAccount $account, int $order): bool
    {
        $tender = DB::table('order_wallet_payments')->where('tenant_id', $account->tenant_id)->where('wallet_account_id', $account->id)
            ->where('order_id', $order);
        if ((clone $tender)->where('status', 2)->whereNotNull('capture_ledger_entry_id')->exists()) {
            return true;
        }

        return (clone $tender)->where('status', 3)->whereNull('capture_ledger_entry_id')->exists()
            && DB::table('orders')->where('tenant_id', $account->tenant_id)->where('id', $order)
                ->where('status', OrderStatusCode::CANCELLED->value)
                ->whereNotIn('payment_status', [4, 6, 7])->exists();
    }
}
