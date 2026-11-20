<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Services;

use App\Support\ApiPagination;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Refund\App\Enums\RefundDestination;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\SettlementPayout\App\Contracts\SettlementPaymentEvidenceServiceInterface;
use Modules\SettlementPayout\App\Contracts\SettlementRepositoryInterface;
use Modules\SettlementPayout\App\Enums\SettlementPaymentEvidenceKind as Kind;
use Modules\SettlementPayout\App\Exceptions\SettlementPaymentEvidenceHold;
use Modules\SettlementPayout\App\Models\SettlementPaymentEvidence;
use Modules\SettlementPayout\App\Repositories\SettlementPaymentEvidenceRepository;
use Modules\SettlementPayout\App\Support\SettlementMath;
use Modules\SettlementPayout\App\Support\SourceEventKeyBuilder;

final readonly class SettlementPaymentEvidenceService implements SettlementPaymentEvidenceServiceInterface
{
    public function __construct(private SettlementRepositoryInterface $settlements, private SettlementPaymentEvidenceRepository $evidence) {}

    public function list(int $tenantId, array $filters): LengthAwarePaginator
    {
        return $this->evidence->forTenant($tenantId)
            ->with('currency:id,code')
            ->when(isset($filters['order_id']), fn ($query) => $query->where('order_id', $filters['order_id']))
            ->when(isset($filters['kind']), fn ($query) => $query->where('kind', $filters['kind']))
            ->when($filters['pending'] ?? false, fn ($query) => $query->whereNull('reviewed_at'))
            ->orderByDesc('id')->paginate(ApiPagination::limit($filters['per_page'] ?? 20));
    }

    public function submit(int $tenantId, int $actorId, array $input): SettlementPaymentEvidence
    {
        return DB::transaction(function () use ($tenantId, $actorId, $input): SettlementPaymentEvidence {
            $this->settlements->lockTenant($tenantId);
            $kind = Kind::from((int) $input['kind']);
            $order = $this->evidence->order($tenantId, (int) $input['order_id']);
            abort_if($order === null, 404);
            $payment = $this->evidence->capturedPayment($tenantId, (int) $input['payment_id'], $order);
            abort_if($payment === null, 404);
            $attributes = [
                'tenant_id' => $tenantId, 'vendor_id' => (int) $order->vendor_id, 'currency_id' => (int) $order->currency_id,
                'order_id' => (int) $order->id, 'payment_id' => (int) $payment->id, 'kind' => $kind,
                'reference' => strtolower($input['reference']), 'evidence_sha256' => strtolower($input['evidence_sha256']),
                'case_reference' => isset($input['case_reference']) ? strtolower($input['case_reference']) : null,
                'provider_transaction_reference' => $input['provider_transaction_reference'] ?? null,
                'movement_reference' => isset($input['movement_reference']) ? strtolower($input['movement_reference']) : null,
                'movement_amount' => isset($input['movement_amount']) ? SettlementMath::normalizeScale($input['movement_amount']) : null,
                'seller_principal' => isset($input['seller_principal']) ? SettlementMath::normalizeScale($input['seller_principal']) : null,
                'reverses_id' => isset($input['reverses_id']) ? (int) $input['reverses_id'] : null,
                'refund_id' => isset($input['refund_id']) ? (int) $input['refund_id'] : null,
                'amount' => SettlementMath::normalizeScale($input['amount']),
                'effective_at' => CarbonImmutable::parse($input['effective_at'])->utc()->format('Y-m-d H:i:s'),
            ];
            $existing = $this->evidence->forTenant($tenantId)->where('reference', $attributes['reference'])->first();
            if ($existing !== null) {
                $inputRecord = new SettlementPaymentEvidence($attributes);
                $this->require($existing->only(array_keys($attributes)) == $inputRecord->only(array_keys($attributes)), 'reference-conflict');

                return $existing->load('currency:id,code');
            }

            $entry = new SettlementPaymentEvidence($attributes);
            $earliest = $kind->isCod() ? ($order->placed_at ?? $order->created_at ?? $payment->paid_at) : $payment->paid_at;
            $this->require($attributes['effective_at'] <= now('UTC')->format('Y-m-d H:i:s')
                && $attributes['effective_at'] >= CarbonImmutable::parse($earliest, 'UTC')->format('Y-m-d H:i:s'), 'invalid-time');
            $effect = $this->checkedEffect($entry, $order, $payment);
            $key = match ($kind) {
                Kind::CHARGEBACK => $this->chargebackDecisionKey($entry, $payment),
                Kind::SECOND_CHARGEBACK => 'second:'.$entry->reverses_id,
                Kind::MARKETPLACE_COD, Kind::SELLER_COD => 'cod:'.$entry->order_id,
                Kind::MARKETPLACE_COD_REFUND, Kind::SELLER_COD_REFUND => 'refund:'.$entry->refund_id,
                Kind::CHARGEBACK_REVERSAL => null,
            };
            if ($key !== null) {
                $this->require(! $this->evidence->forTenant($tenantId)->where('decision_key', $key)->exists(), 'reference-conflict');
            }
            $ledgerTime = $this->ledgerTime($entry, $payment);
            $entry->forceFill(['decision_key' => $key, 'seller_effect' => $effect, 'submitted_by_id' => $actorId,
                'submitted_at' => now('UTC'), 'ledger_effective_at' => $ledgerTime])->save();

            return $entry->load('currency:id,code');
        });
    }

    public function review(int $tenantId, int $actorId, int $id, bool $approved, string $note): SettlementPaymentEvidence
    {
        return DB::transaction(function () use ($tenantId, $actorId, $id, $approved, $note): SettlementPaymentEvidence {
            $this->settlements->lockTenant($tenantId);
            $row = $this->evidence->forTenant($tenantId)->whereKey($id)->lockForUpdate()->firstOrFail();
            $this->require((int) $row->submitted_by_id !== $actorId, 'independent-review');
            if ($row->reviewed_at !== null) {
                $this->require($approved === $row->approved && $note === $row->review_note, 'reference-conflict');

                return $row->load('currency:id,code');
            }
            if ($approved) {
                $order = $this->evidence->order($tenantId, (int) $row->order_id);
                $payment = $order === null ? null : $this->evidence->capturedPayment($tenantId, (int) $row->payment_id, $order);
                $this->require($payment !== null && (int) $order->vendor_id === (int) $row->vendor_id && (int) $order->currency_id === (int) $row->currency_id, 'invalid-payment');
                $this->require(SettlementMath::cmp($row->seller_effect, $this->checkedEffect($row, $order, $payment)) === 0, 'amount-conflict');
                $this->require($row->ledger_effective_at->equalTo($this->ledgerTime($row, $payment)), 'invalid-time');
            }
            $now = now('UTC');
            $row->forceFill([
                'approved' => $approved, 'reviewed_by_id' => $actorId, 'reviewed_at' => $now, 'review_note' => $note,
                'decision_key' => $approved ? $row->decision_key : null,
                'posted_at' => $approved && SettlementMath::cmp($row->seller_effect, '0') === 0 ? $now : null,
            ])->save();

            return $row->load('currency:id,code');
        });
    }

    private function checkedEffect(SettlementPaymentEvidence $row, object $order, object $payment): string
    {
        $allocation = $this->evidence->allocation((int) $row->tenant_id, $order, $payment);
        $capture = $allocation->external_amount ?? $payment->amount;
        $this->require($allocation !== null || (int) $payment->order_id === (int) $order->id, 'invalid-payment');
        $this->require(SettlementMath::cmp($row->amount, '0') > 0, 'amount-conflict');
        if ($row->kind->isCod()) {
            $this->require($payment->provider === PaymentGatewayProvider::COD->value, 'invalid-payment');
            if ($row->kind->isCodRefund()) {
                return $this->codRefundEffect($row);
            }
            $this->require(SettlementMath::cmp($row->amount, (string) $capture) === 0, 'amount-conflict');
            if ($row->kind === Kind::MARKETPLACE_COD) {
                return '0.00';
            }
            $sellerGross = $this->saleGross($row);
            $this->require(SettlementMath::cmp($sellerGross, '0') > 0, 'amount-conflict');
            $internal = SettlementMath::add((string) ($allocation->wallet_amount ?? $order->wallet_total), (string) ($allocation->gift_card_amount ?? $order->gift_card_total));
            $principal = $sellerGross;
            if (SettlementMath::cmp($internal, '0') > 0) {
                $this->require($allocation !== null && $row->seller_principal !== null
                    && SettlementMath::cmp($sellerGross, SettlementMath::add($row->amount, $internal)) <= 0, 'invalid-payment');
                $principal = $row->seller_principal;
                $this->require(SettlementMath::cmp($principal, bcsub($sellerGross, $internal, 2)) >= 0
                    && SettlementMath::cmp($principal, '0') >= 0 && SettlementMath::cmp($principal, $sellerGross) <= 0, 'amount-conflict');
            } elseif ($row->seller_principal !== null) {
                $this->require(SettlementMath::cmp($row->seller_principal, $principal) === 0, 'amount-conflict');
            }
            $this->require(SettlementMath::cmp($principal, $row->amount) <= 0, 'amount-conflict');

            return bcsub('0', $principal, 2);
        }

        $this->require($payment->provider === PaymentGatewayProvider::PAYMOB->value && $row->case_reference !== null
            && $payment->provider_transaction_id !== null && $row->provider_transaction_reference !== null
            && hash_equals($payment->provider_transaction_id, $row->provider_transaction_reference), 'invalid-payment');
        if ($this->evidence->isSharedPayment($payment)) {
            $this->assertSharedMovement($row, $payment);
        } else {
            $this->require($row->movement_reference === null && $row->movement_amount === null, 'invalid-payment');
        }
        $this->require(SettlementMath::cmp($row->amount, (string) $capture) <= 0, 'amount-conflict');
        if ($row->kind !== Kind::CHARGEBACK) {
            $debitKinds = $row->kind === Kind::SECOND_CHARGEBACK ? [Kind::CHARGEBACK->value] : [Kind::CHARGEBACK->value, Kind::SECOND_CHARGEBACK->value];
            $case = $this->evidence->chargebacks((int) $row->tenant_id, (int) $row->order_id)
                ->where('payment_id', $row->payment_id)->where('case_reference', $row->case_reference);
            $original = (clone $case)->whereKey($row->reverses_id)->whereIn('kind', $debitKinds)->first();
            $this->require($original !== null && $row->effective_at->gte($original->effective_at), 'invalid-reversal');
            $reversed = '0.00';
            $credits = $case->where('reverses_id', $original->id)->where('kind', Kind::CHARGEBACK_REVERSAL->value);
            if ($row->kind === Kind::SECOND_CHARGEBACK) {
                $credits->where('effective_at', '<=', $row->effective_at->utc()->format('Y-m-d H:i:s'));
            }
            foreach ($credits->pluck('amount') as $amount) {
                $reversed = bcadd($reversed, (string) $amount, 2);
            }
            if ($row->kind === Kind::CHARGEBACK_REVERSAL) {
                $this->require(SettlementMath::cmp($row->amount, bcsub($original->amount, $reversed, 2)) <= 0, 'amount-conflict');

                return $row->amount;
            }
            $this->require(SettlementMath::cmp($row->amount, $reversed) <= 0, 'amount-conflict');
        }

        // The processor total contains shipping and possibly other sellers. An operator must prove the merchant principal.
        $gross = $this->saleGross($row);
        $this->require(SettlementMath::cmp($row->amount, $gross) <= 0, 'amount-conflict');
        $remaining = bcsub($gross, $this->refundGross((int) $row->tenant_id, (int) $row->order_id), 2);
        foreach ($this->evidence->chargebacks((int) $row->tenant_id, (int) $row->order_id)->pluck('seller_effect') as $effect) {
            $remaining = bcadd($remaining, (string) $effect, 2);
        }
        $this->require(SettlementMath::cmp($row->amount, $remaining) <= 0, 'amount-conflict');

        return bcsub('0', $row->amount, 2);
    }

    private function chargebackDecisionKey(SettlementPaymentEvidence $entry, object $payment): string
    {
        $order = $this->evidence->isSharedPayment($payment) ? $entry->order_id.':' : '';

        return 'chargeback:'.$entry->payment_id.':'.$order.hash('sha256', $entry->case_reference);
    }

    private function assertSharedMovement(SettlementPaymentEvidence $entry, object $payment): void
    {
        $this->require($entry->movement_reference !== null && $entry->movement_amount !== null
            && SettlementMath::cmp($entry->movement_amount, (string) $payment->amount) <= 0, 'invalid-payment');
        $this->require(! $this->evidence->movementHasConflictingIdentity($entry), 'reference-conflict');
        $allocated = $entry->amount;
        foreach ($this->evidence->movementAllocations($entry) as $other) {
            $this->require($other->movement_reference === $entry->movement_reference && $other->movement_amount === $entry->movement_amount
                && $other->evidence_sha256 === $entry->evidence_sha256 && $other->effective_at->eq($entry->effective_at), 'reference-conflict');
            $this->require((int) $other->order_id !== (int) $entry->order_id, 'reference-conflict');
            $allocated = SettlementMath::add($allocated, $other->amount);
        }
        $this->require(SettlementMath::cmp($allocated, $entry->movement_amount) <= 0, 'amount-conflict');
        if ($entry->exists) {
            $this->require(SettlementMath::cmp($allocated, $entry->movement_amount) === 0, 'amount-conflict');
        }
    }

    private function codRefundEffect(SettlementPaymentEvidence $row): string
    {
        $custody = $this->evidence->forTenant((int) $row->tenant_id)->where('payment_id', $row->payment_id)->where('order_id', $row->order_id)
            ->where('kind', Kind::SELLER_COD->value)->where('approved', 1)->first();
        $refund = $this->evidence->orderRefunds((int) $row->tenant_id, (int) $row->order_id)->where('id', $row->refund_id)
            ->where('status', RefundStatus::SUCCEEDED->value)->where('payment_id', $row->payment_id)->where('currency_id', $row->currency_id)
            ->where('destination', RefundDestination::ORIGINAL_PAYMENT->value)->first();
        $this->require($custody !== null && $refund !== null && $refund->settled_at !== null
            && $row->effective_at->gte(CarbonImmutable::parse($refund->created_at, 'UTC')->startOfSecond()), 'invalid-payment');
        $gross = $this->refundGross((int) $row->tenant_id, (int) $row->order_id, (int) $row->refund_id);
        $this->require(SettlementMath::cmp($row->amount, (string) $refund->amount) === 0
            && SettlementMath::cmp($gross, $row->amount) <= 0, 'amount-conflict');

        return $row->kind === Kind::SELLER_COD_REFUND ? $gross : '0.00';
    }

    private function ledgerTime(SettlementPaymentEvidence $row, object $payment): CarbonImmutable
    {
        // Custody corrects the accounting for the original capture or refund.
        // Retain the separate date on which the external proof recorded cash movement.
        $source = match ($row->kind) {
            Kind::SELLER_COD => $payment->paid_at,
            Kind::SELLER_COD_REFUND, Kind::MARKETPLACE_COD_REFUND => $this->evidence->orderRefunds((int) $row->tenant_id, (int) $row->order_id)
                ->where('id', $row->refund_id)->value('settled_at'),
            default => $row->effective_at,
        };

        return CarbonImmutable::parse($source, 'UTC')->startOfSecond();
    }

    private function saleGross(SettlementPaymentEvidence $row): string
    {
        $total = '0.00';
        foreach ($this->evidence->saleAmounts((int) $row->tenant_id, (int) $row->vendor_id, (int) $row->currency_id, (int) $row->order_id) as $sale) {
            $total = SettlementMath::add($total, (string) $sale->gross_amount);
        }

        return $total;
    }

    private function refundGross(int $tenantId, int $orderId, ?int $refundId = null): string
    {
        $total = '0.00';
        foreach ($this->evidence->refundAmounts($tenantId, $orderId, $refundId) as $refund) {
            $total = SettlementMath::add($total, SettlementMath::add((string) $refund->amount, (string) $refund->tax_amount));
        }

        return $total;
    }

    public function assertCustody(int $tenantId, array $orderIds, array $refundIds, ?string $periodEnd = null): void
    {
        foreach ($this->evidence->codOrders($tenantId, $orderIds) as $orderId) {
            $custody = $this->evidence->forTenant($tenantId)->where('decision_key', 'cod:'.$orderId)->where('approved', 1)->first();
            if ($custody === null || ($periodEnd !== null && $custody->kind === Kind::SELLER_COD && $custody->posted_at === null
                    && $custody->ledger_effective_at->gte(CarbonImmutable::parse($periodEnd)))) {
                throw new SettlementPaymentEvidenceHold('unproven_cod_custody', (int) $orderId, (int) $orderId);
            }
            if ($custody->kind !== Kind::SELLER_COD || $refundIds === []) {
                continue;
            }
            foreach (array_chunk($refundIds, 200) as $ids) {
                $refunds = $this->evidence->orderRefunds($tenantId, (int) $orderId)->where('destination', RefundDestination::ORIGINAL_PAYMENT->value)
                    ->whereIn('id', $ids)->pluck('id');
                foreach ($refunds as $refundId) {
                    if (! $this->evidence->forTenant($tenantId)->where('decision_key', 'refund:'.$refundId)->where('approved', 1)
                        ->when($periodEnd !== null, fn ($query) => $query->where('ledger_effective_at', '<', CarbonImmutable::parse($periodEnd)->utc()->format('Y-m-d H:i:s')))->exists()) {
                        throw new SettlementPaymentEvidenceHold('unproven_cod_refund_payer', (int) $refundId, (int) $orderId);
                    }
                }
            }
        }
    }

    public function assertRefundCoverage(int $tenantId, array $orderIds): void
    {
        foreach ($this->evidence->chargebackGroups($tenantId, $orderIds) as $orderId => $entries) {
            $example = $entries->first();
            $exposure = bcsub($this->saleGross($example), $this->refundGross($tenantId, (int) $orderId), 2);
            foreach ($entries as $entry) {
                $exposure = bcadd($exposure, $entry->seller_effect, 2);
            }
            if (SettlementMath::isNegative($exposure)) {
                throw new SettlementPaymentEvidenceHold('overlapping_chargeback_refund', (int) $example->id, (int) $orderId);
            }
        }
    }

    public function assertSharedMovementCoverage(int $tenantId, array $orderIds): void
    {
        foreach ($this->evidence->sharedMovementGroupsForOrders($tenantId, $orderIds) as $group) {
            $entry = $group->first();
            $approved = '0.00';
            foreach ($group as $allocation) {
                if ($allocation->approved) {
                    $approved = SettlementMath::add($approved, $allocation->amount);
                }
            }
            if (SettlementMath::cmp($approved, $entry->movement_amount) !== 0) {
                throw new SettlementPaymentEvidenceHold('unallocated_shared_chargeback', (int) $entry->id, (int) $entry->order_id);
            }
        }
    }

    public function pendingDebits(int $tenantId, int $vendorId, int $currencyId): string
    {
        $debits = '0.00';
        foreach ($this->evidence->unposted($tenantId, $vendorId, $currencyId)
            ->where('seller_effect', '<', 0)->where(fn ($query) => $query->whereNull('approved')->orWhere('approved', 1))->pluck('seller_effect') as $effect) {
            $debits = bcsub($debits, (string) $effect, 2);
        }

        return $debits;
    }

    public function postingSources(int $tenantId, int $vendorId, int $currencyId, string $end, array $refundAmounts): iterable
    {
        $cutoff = CarbonImmutable::parse($end, 'UTC')->format('Y-m-d H:i:s');
        foreach ($this->evidence->unposted($tenantId, $vendorId, $currencyId)->where('approved', 1)->where('ledger_effective_at', '<', $cutoff)->lazyById() as $row) {
            if ($row->kind === Kind::SELLER_COD_REFUND && ! $this->hasMatchingRefundDebits($row, $refundAmounts)) {
                if (isset($refundAmounts[$row->refund_id])) {
                    throw new SettlementPaymentEvidenceHold('cod_refund_allocation_mismatch', (int) $row->id, (int) $row->order_id);
                }
                continue;
            }
            $kind = match ($row->kind) {
                Kind::CHARGEBACK, Kind::SECOND_CHARGEBACK => 'chargeback',
                Kind::CHARGEBACK_REVERSAL => 'chargeback_reversal',
                Kind::SELLER_COD => 'seller_cod_collected',
                Kind::SELLER_COD_REFUND => 'seller_cod_refunded',
                default => throw new \LogicException('Unexpected payment evidence movement.'),
            };
            yield [
                'id' => (int) $row->id, 'kind' => $kind, 'amount' => $row->seller_effect,
                'key' => SourceEventKeyBuilder::forFinancialSource($tenantId, $kind, (int) $row->id),
                'order_id' => (int) $row->order_id, 'effective_at' => $row->ledger_effective_at->utc()->toIso8601String(),
                'refund_id' => $row->refund_id, 'payment_evidence_id' => (int) $row->id,
            ];
        }
    }

    private function hasMatchingRefundDebits(SettlementPaymentEvidence $row, array $refundAmounts): bool
    {
        $amount = $refundAmounts[$row->refund_id] ?? '0.00';
        foreach ($this->evidence->postedRefundAmounts($row) as $posted) {
            $amount = SettlementMath::add($amount, (string) $posted);
        }

        return SettlementMath::cmp(bcsub('0', $amount, 2), $row->seller_effect) === 0;
    }

    public function markPosted(int $tenantId, int $id): void
    {
        $updated = $this->evidence->forTenant($tenantId)->whereKey($id)->whereNull('posted_at')->where('approved', 1)->update(['posted_at' => now('UTC')]);
        if ($updated !== 1) {
            throw new \LogicException('Payment evidence was already posted.');
        }
    }

    public function wasPosted(int $tenantId, int $id): bool
    {
        return $this->evidence->forTenant($tenantId)->whereKey($id)->where('approved', 1)->whereNotNull('posted_at')->exists();
    }

    private function require(bool $condition, string $message): void
    {
        abort_unless($condition, 409, __('settlementpayout::app.payment-evidence.'.$message));
    }
}
