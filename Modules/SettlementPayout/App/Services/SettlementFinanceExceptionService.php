<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Commission\App\Contracts\CommissionAvailabilityInterface;
use Modules\Commission\App\Contracts\CommissionSettlementReviewReadInterface;
use Modules\Refund\App\Contracts\SettledRefundLinesReadInterface;
use Modules\Refund\App\Exceptions\RefundSettlementEvidenceException;
use Modules\SettlementPayout\App\Contracts\SettlementFinanceExceptionRepositoryInterface;
use Modules\SettlementPayout\App\Contracts\SettlementFinanceExceptionServiceInterface;
use Modules\SettlementPayout\App\Contracts\SettlementPostingEvidenceInterface;
use Modules\SettlementPayout\App\DTOs\SettlementGenerationData;
use Modules\SettlementPayout\App\Enums\SettlementExceptionReason;
use Modules\SettlementPayout\App\Enums\SettlementExceptionReviewAction;
use Modules\SettlementPayout\App\Enums\SettlementExceptionStatus;
use Modules\SettlementPayout\App\Exceptions\SettlementPaymentEvidenceHold;
use Modules\SettlementPayout\App\Exceptions\SettlementSourceBlockedException;
use Modules\SettlementPayout\App\Models\SettlementFinanceException;

final readonly class SettlementFinanceExceptionService implements SettlementFinanceExceptionServiceInterface
{
    public function __construct(
        private SettlementFinanceExceptionRepositoryInterface $repository,
        private CommissionSettlementReviewReadInterface $reviewEvidence,
        private SettledRefundLinesReadInterface $refunds,
        private TenantContextInterface $tenantContext,
        private CommissionAvailabilityInterface $availability,
        private SettlementPostingEvidenceInterface $paymentEvidence,
    ) {}

    public function list(int $tenantId, array $filters, int $perPage, int $page): LengthAwarePaginator
    {
        $this->assertScope($tenantId);

        return $this->repository->listForTenant($tenantId, $filters, $perPage, $page);
    }

    public function find(int $tenantId, int $id): SettlementFinanceException
    {
        $this->assertScope($tenantId);

        return $this->repository->loadReviewHistory($this->repository->findForTenant($tenantId, $id));
    }

    public function review(int $tenantId, int $id, int $actorId, SettlementExceptionReviewAction $action, string $note): SettlementFinanceException
    {
        $this->assertScope($tenantId);

        return DB::transaction(function () use ($tenantId, $id, $actorId, $action, $note): SettlementFinanceException {
            if ($action === SettlementExceptionReviewAction::APPROVE_SUBSIDY) {
                $this->repository->lockTenantForReview($tenantId);
            }
            $case = $this->repository->findForTenant($tenantId, $id, lock: true);
            $next = $case->status;
            if ($action === SettlementExceptionReviewAction::APPROVE_SUBSIDY) {
                abort_unless($case->reason === SettlementExceptionReason::ZERO_BUYER_PAID_SUBSIDY, 409);
                if ($case->status === SettlementExceptionStatus::RESOLVED) {
                    return $this->repository->loadReviewHistory($case);
                }
                abort_unless($this->availability->approveSubsidy($tenantId, $case->vendor_id, $case->currency_id, $case->source_id), 409);
                $next = SettlementExceptionStatus::RESOLVED;
            } elseif ($case->status !== SettlementExceptionStatus::RESOLVED) {
                $next = $action === SettlementExceptionReviewAction::RECHECK && $this->proofClearsHold($case)
                    ? SettlementExceptionStatus::RESOLVED
                    : SettlementExceptionStatus::ACKNOWLEDGED;
            }
            $case->status = $next;
            $this->repository->recordReview($case, ['actor_id' => $actorId, 'action' => $action, 'note' => $note, 'resulting_status' => $next]);

            return $this->repository->loadReviewHistory($case);
        }, 3);
    }

    public function recordBlocked(SettlementGenerationData $data, SettlementSourceBlockedException $blocked): void
    {
        $this->assertScope($data->tenantId);
        $hold = $blocked->sourceHold;
        $reason = SettlementExceptionReason::fromKey($hold->reason)
            ?? throw new \LogicException('Unrecognized commission settlement review reason.');
        $this->repository->recordDetection($data->tenantId, $data->vendorId, $data->currencyId, $reason,
            $hold->sourceId, $hold->orderId, $hold->orderItemId, $blocked->from, $blocked->to);
    }

    public function discoverSubsidyHolds(): void
    {
        $cursorKey = 'settlement-payout.finance-exceptions.subsidy-cursor';
        $limit = 200;
        $rows = $this->reviewEvidence->subsidyReviewPage((int) Cache::get($cursorKey, 0), $limit);
        foreach ($rows as $row) {
            $this->repository->recordDetection($row['tenant_id'], $row['vendor_id'], $row['currency_id'], SettlementExceptionReason::ZERO_BUYER_PAID_SUBSIDY,
                $row['source_id'], $row['order_id'], $row['order_item_id']);
        }
        Cache::put($cursorKey, count($rows) === $limit ? $rows[array_key_last($rows)]['source_id'] : 0, now()->addDay());
    }

    private function proofClearsHold(SettlementFinanceException $case): bool
    {
        try {
            return match ($case->reason) {
                SettlementExceptionReason::FUNDED_CAPTURE => $this->reviewEvidence->hasRepairedCapture(
                    $case->tenant_id, $case->vendor_id, $case->currency_id, $case->order_id, $case->order_item_id),
                SettlementExceptionReason::ZERO_BUYER_PAID_SUBSIDY => $this->reviewEvidence->hasClearedSubsidyReview(
                    $case->tenant_id, $case->vendor_id, $case->currency_id, $case->source_id),
                SettlementExceptionReason::UNPROVEN_FEE_REVERSAL => $this->reviewEvidence->hasProvenFeeReversal(
                    $case->tenant_id, $case->vendor_id, $case->currency_id, $case->source_id),
                SettlementExceptionReason::UNPROVEN_COD_CUSTODY, SettlementExceptionReason::UNPROVEN_COD_REFUND_PAYER,
                SettlementExceptionReason::OVERLAPPING_CHARGEBACK_REFUND => $this->paymentEvidenceClears($case),
                SettlementExceptionReason::COD_REFUND_ALLOCATION_MISMATCH => $this->paymentEvidence->wasPosted((int) $case->tenant_id, (int) $case->source_id),
                SettlementExceptionReason::UNALLOCATED_SHARED_CHARGEBACK => $this->sharedChargebackClears($case),
                default => $this->refundLineIsProven($case),
            };
        } catch (RefundSettlementEvidenceException|SettlementPaymentEvidenceHold) {
            return false;
        }
    }

    private function sharedChargebackClears(SettlementFinanceException $case): bool
    {
        $this->paymentEvidence->assertSharedMovementCoverage((int) $case->tenant_id, [(int) $case->order_id]);

        return true;
    }

    private function paymentEvidenceClears(SettlementFinanceException $case): bool
    {
        if ($case->reason === SettlementExceptionReason::OVERLAPPING_CHARGEBACK_REFUND) {
            $this->paymentEvidence->assertRefundCoverage((int) $case->tenant_id, [(int) $case->order_id]);
        } else {
            $refunds = $case->reason === SettlementExceptionReason::UNPROVEN_COD_REFUND_PAYER ? [(int) $case->source_id] : [];
            $this->paymentEvidence->assertCustody((int) $case->tenant_id, [(int) $case->order_id], $refunds);
        }

        return true;
    }

    private function refundLineIsProven(SettlementFinanceException $case): bool
    {
        $lines = $this->refunds->forOrderItems($case->tenant_id, $case->vendor_id, $case->currency_id, [$case->order_item_id]);

        return collect($lines)->contains(fn (array $line): bool => $line['id'] === (int) $case->source_id && $line['order_id'] === (int) $case->order_id);
    }

    private function assertScope(int $tenantId): void
    {
        abort_unless($tenantId > 0 && ($this->tenantContext->id() === null || $this->tenantContext->id() === $tenantId), 404);
    }
}
