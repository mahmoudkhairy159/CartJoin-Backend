<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Commission\App\Contracts\CommissionServiceInterface;
use Modules\Commission\App\Exceptions\CommissionSettlementSourceHold;
use Modules\Refund\App\Exceptions\RefundSettlementEvidenceException;
use Modules\SettlementPayout\App\Contracts\SellerBalanceRepositoryInterface;
use Modules\SettlementPayout\App\Contracts\SellerBalanceServiceInterface;
use Modules\SettlementPayout\App\Contracts\SettlementCurrencyRepositoryInterface;
use Modules\SettlementPayout\App\Contracts\SettlementLineRepositoryInterface;
use Modules\SettlementPayout\App\Contracts\SettlementPaymentEvidenceRepositoryInterface;
use Modules\SettlementPayout\App\Contracts\SettlementPostingEvidenceInterface;
use Modules\SettlementPayout\App\Contracts\SettlementRepositoryInterface;
use Modules\SettlementPayout\App\Contracts\TenantVendorSettlementSettingRepositoryInterface;
use Modules\SettlementPayout\App\Enums\PayoutStatus;
use Modules\SettlementPayout\App\Enums\SettlementLineType;
use Modules\SettlementPayout\App\Enums\SettlementStatus;
use Modules\SettlementPayout\App\Exceptions\SellerBalanceConflictException;
use Modules\SettlementPayout\App\Exceptions\SettlementPaymentEvidenceHold;
use Modules\SettlementPayout\App\Models\Settlement;
use Modules\SettlementPayout\App\Support\SettlementMath;
use Modules\SettlementPayout\App\Support\SourceEventKeyBuilder;

class SellerBalanceService implements SellerBalanceServiceInterface
{
    public function __construct(
        private readonly SellerBalanceRepositoryInterface $balances,
        private readonly SettlementRepositoryInterface $settlements,
        private readonly TenantVendorSettlementSettingRepositoryInterface $settings,
        private readonly SettlementCurrencyRepositoryInterface $currencies,
        private readonly CommissionServiceInterface $commission,
        private readonly SettlementPostingEvidenceInterface $paymentEvidence,
        private readonly SettlementPaymentEvidenceRepositoryInterface $evidence,
        private readonly SettlementLineRepositoryInterface $lines,
    ) {}

    public function show(int $tenantId, int $vendorId, int $currencyId): array
    {
        return DB::transaction(function () use ($tenantId, $vendorId, $currencyId): array {
            $this->settlements->lockTenant($tenantId);
            abort_unless($this->currencies->existsForId($currencyId), 404);
            abort_unless($this->settings->approved($tenantId, $vendorId), 404);
            $setting = $this->settings->findForRelationship($tenantId, $vendorId);
            $windDown = $setting !== null && (int) $setting->currency_id !== $currencyId;
            abort_if($windDown && $this->currencies->windDownTerms($setting, $currencyId) === null, 404);

            return $this->position($tenantId, $vendorId, $currencyId) + [
                'vendor_id' => $vendorId, 'currency_id' => $currencyId, 'wind_down' => $windDown,
            ];
        });
    }

    public function assertPayable(Settlement $statement): void
    {
        try {
            $tenantId = (int) $statement->tenant_id;
            $orders = $this->evidence->statementOrderIds($tenantId, (int) $statement->id);
            $this->paymentEvidence->assertCustody($tenantId, $orders, []);
            $this->paymentEvidence->assertSharedMovementCoverage($tenantId, $orders);
        } catch (SettlementPaymentEvidenceHold $hold) {
            throw new SellerBalanceConflictException($hold->getMessage());
        }
        $balance = $this->position((int) $statement->tenant_id, (int) $statement->vendor_id,
            (int) $statement->currency_id, (int) $statement->id);
        if (SettlementMath::cmp($balance['available_to_payout'], (string) $statement->net_amount) < 0) {
            throw new SellerBalanceConflictException(__('settlementpayout::app.errors.seller-balance-insufficient'));
        }
    }

    private function position(int $tenantId, int $vendorId, int $currencyId, ?int $excludeReservation = null): array
    {
        $posted = '0.00';
        $disputed = '0.00';
        $statement = null;
        $lineTotal = '0.00';
        foreach ($this->balances->statementRows($tenantId, $vendorId, $currencyId) as $row) {
            if ($statement?->statement_id !== $row->statement_id) {
                $this->assertStatementTotal($statement, $lineTotal);
                $statement = $row;
                $lineTotal = '0.00';
                if ((int) $row->status === SettlementStatus::DISPUTED->value) {
                    $disputed = SettlementMath::add($disputed, $this->positive((string) $row->net_amount));
                }
            }
            if ($row->line_id === null) {
                continue;
            }
            if ($row->closed_at === null || (int) $row->vendor_id !== $vendorId || (int) $row->currency_id !== $currencyId) {
                throw $this->incomplete();
            }
            $amount = (string) $row->amount;
            $lineTotal = SettlementMath::add($lineTotal, $amount);
            if (! in_array((int) $row->line_type, [SettlementLineType::CARRY_FORWARD->value, SettlementLineType::PAYOUT_RETURN->value], true)) {
                $posted = SettlementMath::add($posted, $amount);
            }
        }
        $this->assertStatementTotal($statement, $lineTotal);

        $returned = '0.00';
        foreach ($this->balances->payoutReturns($tenantId, $vendorId, $currencyId) as $return) {
            $returned = SettlementMath::add($returned, (string) $return->amount);
        }
        $posted = SettlementMath::add($posted, $returned);

        $reservations = [];
        $heldReservations = [];
        $paid = '0.00';
        foreach ($this->balances->payoutRows($tenantId, $vendorId, $currencyId) as $row) {
            if ($row->closed_at === null || SettlementMath::cmp((string) $row->amount, (string) $row->net_amount) !== 0) {
                throw $this->incomplete();
            }
            if ((int) $row->status === PayoutStatus::PAID->value) {
                if ($row->transferred_at === null) {
                    throw $this->incomplete();
                }
                $posted = bcsub($posted, (string) $row->amount, 2);
                $paid = SettlementMath::add($paid, (string) $row->amount);
            } elseif ((int) $row->settlement_id !== $excludeReservation) {
                // An ambiguous predecessor and its replacement reserve the same obligation once.
                $reservations[$row->settlement_id] = (string) $row->amount;
                if (in_array((int) $row->status, [PayoutStatus::HELD->value, PayoutStatus::OUTCOME_UNKNOWN->value, PayoutStatus::CANCELLED->value], true)) {
                    $heldReservations[$row->settlement_id] = true;
                }
            }
        }

        $reserved = array_reduce($reservations, SettlementMath::add(...), '0.00');
        $held = array_reduce(array_intersect_key($reservations, $heldReservations), SettlementMath::add(...), '0.00');
        [$refundDebits, $adjustmentDebits] = $statement === null ? ['0.00', '0.00'] : $this->unpostedDebits($tenantId, $vendorId, $currencyId);
        $paymentDebits = $this->paymentEvidence->pendingDebits($tenantId, $vendorId, $currencyId);
        $net = bcsub($posted, SettlementMath::add(SettlementMath::add($refundDebits, $adjustmentDebits), $paymentDebits), 2);

        return [
            'posted_balance' => $posted,
            'unposted_refund_debits' => $refundDebits,
            'unposted_adjustment_debits' => $adjustmentDebits,
            'unposted_payment_evidence_debits' => $paymentDebits,
            'net_balance' => $net,
            'payable' => $this->positive($net),
            'receivable' => $this->positive(bcsub('0', $net, 2)),
            'disputed_credit' => $disputed,
            'reserved_payouts' => $reserved,
            'pending_payouts' => bcsub($reserved, $held, 2),
            'held_payouts' => $held,
            'paid_payouts' => bcsub($paid, $returned, 2),
            'available_to_payout' => $this->positive(bcsub($net, SettlementMath::add($disputed, $reserved), 2)),
        ];
    }

    /** @return array{string, string} */
    private function unpostedDebits(int $tenantId, int $vendorId, int $currencyId): array
    {
        try {
            $sources = $this->commission->settlementSources($tenantId, $vendorId, $currencyId, '1000-01-01T00:00:00Z',
                CarbonImmutable::now('UTC')->addMicrosecond()->format('Y-m-d\TH:i:s.uP'),
                selection: $this->lines->postedSourceSelection($tenantId, $vendorId, $currencyId));
            $refunds = array_filter($sources, static fn (array $source): bool => $source['kind'] === 'refund');
            $shippingDebits = '0.00';
            $now = CarbonImmutable::now('UTC')->addMicrosecond()->format('Y-m-d H:i:s.u');
            foreach ($this->lines->unpostedShippingRefunds($tenantId, $vendorId, $currencyId, '1000-01-01 00:00:00', $now) as $row) {
                $shippingDebits = SettlementMath::add($shippingDebits, (string) $row->shipping_amount);
                $refunds[] = ['order_id' => (int) $row->order_id, 'refund_id' => (int) $row->id];
            }
            $orders = array_values(array_unique(array_column($refunds, 'order_id')));
            $this->paymentEvidence->assertCustody($tenantId, $orders, array_values(array_unique(array_column($refunds, 'refund_id'))));
            $this->paymentEvidence->assertRefundCoverage($tenantId, $orders);
        } catch (CommissionSettlementSourceHold|RefundSettlementEvidenceException|SettlementPaymentEvidenceHold) {
            throw $this->incomplete();
        }

        $effects = [];
        $keys = [];
        $adjustments = [];
        foreach ($sources as $source) {
            if ($source['kind'] === 'manual_adjustment' && SettlementMath::isNegative($source['amount'])) {
                $key = SourceEventKeyBuilder::forAdjustment($tenantId, $source['id']);
                $adjustments[$key] = $source['amount'];
                $keys[] = $key;

                continue;
            }
            if (! in_array($source['kind'], ['refund', 'commission_reversal', 'coupon_funding_reversal', 'price_list_funding_reversal'], true)
                || ! isset($source['commission_id'], $source['refund_id'], $source['order_item_id'])) {
                continue;
            }
            $key = SourceEventKeyBuilder::forFinancialSource($tenantId, $source['kind'], $source['id']);
            $sale = SourceEventKeyBuilder::forFinancialSource($tenantId, 'sale', $source['commission_id']);
            $legacy = $source['kind'] === 'commission_reversal' ? SourceEventKeyBuilder::forAdjustment($tenantId, $source['id']) : null;
            $commission = SourceEventKeyBuilder::forCommission($tenantId, $source['commission_id']);
            $effects[] = [$source, $key, $sale, $commission, $legacy];
            array_push($keys, $key, $sale, $commission);
            if ($legacy !== null) {
                $keys[] = $legacy;
            }
        }
        $posted = $this->balances->postedKeys($tenantId, $vendorId, $currencyId, $keys);
        $refunds = [];
        foreach ($effects as [$source, $key, $sale, $commission, $legacy]) {
            if (isset($posted[$key]) || ($legacy !== null && isset($posted[$legacy]))) {
                continue;
            }
            if (! isset($posted[$sale])) {
                // Historic fee-only statements cannot establish the original seller credit.
                if (isset($posted[$commission])) {
                    throw $this->incomplete();
                }

                continue;
            }
            $group = $source['refund_id'].':'.$source['order_item_id'];
            $refunds[$group] = SettlementMath::add($refunds[$group] ?? '0.00', $source['amount']);
        }

        // A fee credit cannot fund another refund or payout before it posts.
        $debits = $shippingDebits;
        foreach ($refunds as $net) {
            $debits = SettlementMath::add($debits, $this->positive(bcsub('0', $net, 2)));
        }

        $offsets = '0.00';
        foreach (array_diff_key($adjustments, $posted) as $amount) {
            $offsets = bcsub($offsets, $amount, 2);
        }

        return [$debits, $offsets];
    }

    private function assertStatementTotal(?object $statement, string $lineTotal): void
    {
        if ($statement !== null && SettlementMath::cmp((string) $statement->net_amount, $lineTotal) !== 0) {
            throw $this->incomplete();
        }
    }

    private function positive(string $amount): string
    {
        return SettlementMath::isNegative($amount) ? '0.00' : SettlementMath::normalizeScale($amount);
    }

    private function incomplete(): SellerBalanceConflictException
    {
        return new SellerBalanceConflictException(__('settlementpayout::app.errors.seller-balance-incomplete'));
    }
}
