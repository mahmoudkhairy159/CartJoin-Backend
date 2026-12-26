<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Modules\Commission\App\Contracts\CommissionServiceInterface;
use Modules\Commission\App\DTOs\CommissionAdjustmentData;
use Modules\Commission\App\Enums\CommissionAdjustmentType;
use Modules\Commission\App\Models\CommissionAdjustment;
use Modules\SettlementPayout\App\Contracts\MerchantStatementReconciliationInterface;
use Modules\SettlementPayout\App\Contracts\SellerBalanceServiceInterface;
use Modules\SettlementPayout\App\Contracts\SettlementLineRepositoryInterface;
use Modules\SettlementPayout\App\Contracts\SettlementPayoutServiceInterface;
use Modules\SettlementPayout\App\Contracts\PayoutRepositoryInterface;
use Modules\SettlementPayout\App\Contracts\SettlementRepositoryInterface;
use Modules\SettlementPayout\App\DTOs\ManualPayoutData;
use Modules\SettlementPayout\App\DTOs\PayoutEvidenceData;
use Modules\SettlementPayout\App\DTOs\PayoutRecoveryData;
use Modules\SettlementPayout\App\DTOs\SettlementApprovalData;
use Modules\SettlementPayout\App\Enums\PayoutEventProcessingStatus;
use Modules\SettlementPayout\App\Enums\PayoutEventType;
use Modules\SettlementPayout\App\Enums\PayoutEvidenceOutcome;
use Modules\SettlementPayout\App\Enums\PayoutStatus;
use Modules\SettlementPayout\App\Enums\SettlementLineType;
use Modules\SettlementPayout\App\Enums\SettlementStatus;
use Modules\SettlementPayout\App\Exceptions\DuplicatePayoutReferenceException;
use Modules\SettlementPayout\App\Exceptions\IneligibleApprovalException;
use Modules\SettlementPayout\App\Exceptions\InvalidPayoutTransitionException;
use Modules\SettlementPayout\App\Exceptions\InvalidSettlementTransitionException;
use Modules\SettlementPayout\App\Exceptions\PayoutNotAvailableException;
use Modules\SettlementPayout\App\Exceptions\PayoutRecoveryConflictException;
use Modules\SettlementPayout\App\Exceptions\SellerBalanceConflictException;
use Modules\SettlementPayout\App\Exceptions\SettlementPayoutException;
use Modules\SettlementPayout\App\Models\Payout;
use Modules\SettlementPayout\App\Models\PayoutEvent;
use Modules\SettlementPayout\App\Models\Settlement;
use Modules\SettlementPayout\App\Repositories\PayoutEventRepository;
use Modules\SettlementPayout\App\Repositories\TenantVendorSettlementSettingRepository;
use Modules\SettlementPayout\App\Support\PayoutBankIdentity;
use Modules\SettlementPayout\App\Support\SettlementMath;
use Modules\SettlementPayout\App\Support\SourceEventKeyBuilder;
use Modules\Vendor\App\Contracts\VendorPayoutAccountServiceInterface;
use Modules\Vendor\App\Models\VendorPayoutAccount;

/**
 * Façade for settlement review/approval and the manual payout lifecycle
 * (US3–US6 / REQ-058-009..015). All tenant/vendor scope is resolved inside
 * the service; controllers never pass body ids. Payout-account and
 * commission mutations go through their public contracts only.
 */
class SettlementPayoutService implements SettlementPayoutServiceInterface
{
    public function __construct(
        private readonly SettlementRepositoryInterface $settlements,
        private readonly PayoutRepositoryInterface $payouts,
        private readonly PayoutEventRepository $events,
        private readonly TenantVendorSettlementSettingRepository $settings,
        private readonly VendorPayoutAccountServiceInterface $payoutAccounts,
        private readonly CommissionServiceInterface $commission,
        private readonly SettlementLineRepositoryInterface $lines,
        private readonly MerchantStatementReconciliationInterface $reconciliation,
        private readonly SellerBalanceServiceInterface $balances,
    ) {}

    // --- Reads ----------------------------------------------------------

    public function listSettlements(int $tenantId, array $filters = [], int $perPage = 15, array $with = [])
    {
        return $this->settlements->listScoped($tenantId, $filters, $perPage, $with);
    }

    public function findSettlement(int $tenantId, int $settlementId, array $with = []): ?Settlement
    {
        return $this->settlements->findScoped($tenantId, $settlementId, $with);
    }

    public function listPayouts(int $tenantId, array $filters = [], int $perPage = 15, array $with = [])
    {
        return $this->payouts->listScoped($tenantId, $filters, $perPage, $with);
    }

    public function findPayout(int $tenantId, int $payoutId, array $with = []): ?Payout
    {
        $payout = $this->payouts->findScoped($tenantId, $payoutId, $with);
        if ($payout === null || $payout->status !== PayoutStatus::PENDING) {
            return $payout;
        }

        try {
            $account = $this->payoutAccounts->findOneByTenantId($tenantId, (int) $payout->vendor_payout_account_id);
            $payout->setAttribute('destination_review_required', ! $this->destinationMatchesAccount($payout, $account));
        } catch (\Exception) {
            $payout->setAttribute('destination_review_required', true);
        }

        return $payout;
    }

    // --- Review & approval ---------------------------------------------

    public function approve(SettlementApprovalData $data): Payout
    {
        return DB::transaction(function () use ($data): Payout {
            $this->settlements->lockTenant($data->tenantId);
            $statement = $this->settlements->lockScoped($data->tenantId, $data->settlementId);
            abort_if($statement === null, 404, __('settlementpayout::app.errors.settlement-not-found'));

            [$key, $fingerprints] = $this->actionIdentity(
                $data->tenantId, $data->idempotencyKey, PayoutEventType::CREATED, $statement->id,
                $data->actorId, $data->actorType, [$data->vendorPayoutAccountId, $data->note],
            );
            if ($replay = $this->replayAction($data->tenantId, $key, $fingerprints)) {
                return $replay;
            }
            if ($statement->status !== SettlementStatus::CLOSED) {
                throw InvalidSettlementTransitionException::forApproval($statement->status);
            }
            $account = $this->approvalAccount($statement, $data->vendorPayoutAccountId);
            $this->balances->assertPayable($statement);
            $statement->status = SettlementStatus::APPROVED;
            $statement->approved_at = now();
            $statement->approved_by_id = $data->actorId;
            $statement->approved_by_type = $data->actorType;
            $statement->approval_note = $this->sanitizeText($data->note);
            $statement->save();

            $payout = $this->createPayout($statement, $account, $key);
            $statement->status = SettlementStatus::PAYOUT_PENDING;
            $statement->save();

            $this->recordEvent($payout, PayoutEventType::CREATED, $key, [
                'request_fingerprint' => $fingerprints[0],
                'actor_id' => $data->actorId,
                'actor_type' => $data->actorType,
                'amount' => (string) $payout->amount,
                'vendor_payout_account_id' => $payout->vendor_payout_account_id,
            ]);

            return $payout;
        }, 3);
    }

    public function dispute(int $tenantId, int $settlementId, string $reason, ?int $actorId, ?string $actorType): Settlement
    {
        return DB::transaction(function () use ($tenantId, $settlementId, $reason, $actorId, $actorType): Settlement {
            $this->settlements->lockTenant($tenantId);
            $statement = $this->settlements->lockScoped($tenantId, $settlementId);
            if ($statement === null) {
                abort(404, __('settlementpayout::app.errors.settlement-not-found'));
            }
            if ($statement->status !== SettlementStatus::CLOSED) {
                throw InvalidSettlementTransitionException::forDispute($statement->status);
            }

            if ($statement->balance_rolled_forward_at !== null || $this->lines->carryConsumed($tenantId, $statement->id)) {
                throw new SellerBalanceConflictException(__('settlementpayout::app.errors.balance-carried'));
            }

            $statement->status = SettlementStatus::DISPUTED;
            $statement->dispute_reason = $this->sanitizeText($reason);
            $statement->disputed_at = now();
            $statement->disputed_by_id = $actorId;
            $statement->disputed_by_type = $actorType;
            $statement->save();

            return $statement->fresh();
        });
    }

    public function rollForward(int $tenantId, int $settlementId, string $reason, int $actorId): Settlement
    {
        return DB::transaction(function () use ($tenantId, $settlementId, $reason, $actorId): Settlement {
            $this->settlements->lockTenant($tenantId);
            $statement = $this->settlements->lockScoped($tenantId, $settlementId);
            abort_if($statement === null, 404, __('settlementpayout::app.errors.settlement-not-found'));

            $reason = $this->sanitizeText($reason);
            if ($statement->balance_rolled_forward_at !== null) {
                if ($statement->balance_roll_forward_reason === $reason && (int) $statement->balance_rolled_forward_by_id === $actorId) {
                    return $statement;
                }
                throw new SellerBalanceConflictException(__('settlementpayout::app.errors.balance-carried'));
            }
            if ($statement->closed_at === null || ! in_array($statement->status, [SettlementStatus::CLOSED, SettlementStatus::PAYOUT_PENDING], true)
                || SettlementMath::cmp((string) $statement->net_amount, '0.00') <= 0 || $reason === null || $reason === ''
                || $this->lines->carryConsumed($tenantId, $statement->id)) {
                throw new SellerBalanceConflictException(__('settlementpayout::app.errors.balance-roll-forward-ineligible'));
            }
            $this->assertApprovedRelationship($tenantId, (int) $statement->vendor_id);
            $this->assertStatementIntegrity($statement);
            foreach ($this->payouts->lockAttempts($tenantId, $statement->id) as $attempt) {
                $this->assertPayoutStatus($attempt, [PayoutStatus::CANCELLED], 'rolled forward');
                $this->assertNoTransfer($attempt, $actorId);
            }

            $statement->balance_rolled_forward_at = now();
            $statement->balance_rolled_forward_by_id = $actorId;
            $statement->balance_roll_forward_reason = $reason;
            $statement->save();

            return $statement;
        }, 3);
    }

    public function resolveDispute(int $tenantId, int $settlementId, ?int $actorId, ?string $actorType): Settlement
    {
        return DB::transaction(function () use ($tenantId, $settlementId): Settlement {
            $this->settlements->lockTenant($tenantId);
            $statement = $this->settlements->lockScoped($tenantId, $settlementId);
            if ($statement === null) {
                abort(404, __('settlementpayout::app.errors.settlement-not-found'));
            }
            if ($statement->status !== SettlementStatus::DISPUTED) {
                throw InvalidSettlementTransitionException::forResolve($statement->status);
            }

            $statement->status = SettlementStatus::CLOSED;
            $statement->save();

            return $statement->fresh();
        });
    }

    public function adjust(
        int $tenantId,
        int $settlementId,
        string $amount,
        string $reason,
        string $idempotencyKey,
        ?int $actorId,
        ?string $actorType,
        ?int $vendorId = null,
        ?int $currencyId = null,
    ): CommissionAdjustment {
        $statement = $this->settlements->findScoped($tenantId, $settlementId);
        abort_unless($statement !== null
            && ($vendorId === null || $vendorId === (int) $statement->vendor_id)
            && ($currencyId === null || $currencyId === (int) $statement->currency_id), 404);

        // Append-only: record a Commission adjustment for future inclusion.
        // Never mutates a closed statement (REQ-058-007).
        return $this->commission->recordAdjustment(new CommissionAdjustmentData(
            tenantId: $tenantId,
            vendorId: (int) $statement->vendor_id,
            currencyId: (int) $statement->currency_id,
            amount: SettlementMath::normalizeScale($amount),
            type: CommissionAdjustmentType::MANUAL,
            idempotencyKey: $idempotencyKey,
            reason: $this->sanitizeText($reason),
            actorId: $actorId,
            actorType: $actorType,
            sourceSettlementId: (int) $statement->id,
        ));
    }

    public function requireHistoryPayout(?int $tenantId, int $payoutId): Payout
    {
        $payout = $tenantId === null ? $this->payouts->findAny($payoutId) : $this->payouts->findScoped($tenantId, $payoutId);
        abort_if($payout === null, 404);

        return $payout;
    }

    public function listPayoutHistory(?int $tenantId, int $payoutId, int $perPage): LengthAwarePaginator
    {
        $payout = $this->requireHistoryPayout($tenantId, $payoutId);

        return $this->events->history((int) $payout->tenant_id, (int) $payout->id, $perPage);
    }

    public function eligibleSandboxPayout(int $tenantId, int $payoutId): Payout
    {
        $payout = $this->payouts->findScoped($tenantId, $payoutId, ['currency']);
        abort_if($payout === null, 404);
        $this->assertProcessable($payout, null);

        return $payout;
    }

    public function canApprove(Settlement $statement): bool
    {
        if ($statement->status !== SettlementStatus::CLOSED) {
            return false;
        }
        try {
            $this->assertApprovalTerms($statement);
            $this->balances->assertPayable($statement);

            return true;
        } catch (SettlementPayoutException) {
            return false;
        }
    }

    public function canProcess(Payout $payout, ?int $actorId): bool
    {
        try {
            $this->assertProcessable($payout, $actorId);

            return true;
        } catch (SettlementPayoutException) {
            return false;
        }
    }

    private function assertProcessable(Payout $payout, ?int $actorId): void
    {
        $this->assertPayoutStatus($payout, [PayoutStatus::PENDING], 'processed');
        $this->assertTransferRelationship((int) $payout->tenant_id, (int) $payout->vendor_id);
        $this->assertNoTransfer($payout, $actorId);
        $this->assertResolvedPredecessors($payout, $actorId);
        $this->assertPayoutAccountStillVerified($payout);
        $statement = $this->assertPayoutStatementIntegrity($payout);
        $this->assertCurrentAttempt($payout, $statement);
        $this->balances->assertPayable($statement);
        $this->assertPayoutAvailability($payout, $statement, CarbonImmutable::now('UTC'));
    }

    // --- Manual payout lifecycle ---------------------------------------

    public function markProcessing(int $tenantId, int $payoutId, string $idempotencyKey, ?int $actorId, ?string $actorType, string $bankAccountReference): Payout
    {
        $bankAccount = $this->canonicalBankAccount($bankAccountReference);

        return $this->runPayoutAction($tenantId, $payoutId, $idempotencyKey, PayoutEventType::PROCESSING, $actorId, $actorType, [],
            function (Payout $payout) use ($actorId, $bankAccount): Payout {
                $this->assertProcessable($payout, $actorId);

                $payout->status = PayoutStatus::PROCESSING;
                $payout->processing_at = now();
                $payout->processing_actor_id = $actorId;
                $payout->processing_bank_fingerprint = $this->privateDigest([$bankAccount]);
                $payout->transfer_cycle++;
                $payout->evidence_outcome = null;
                $payout->evidence_verified_at = null;
                $payout->evidence_verified_by_id = null;
                $payout->save();

                return $payout;
            }, [$bankAccount]);
    }

    public function markOutcomeUnknown(int $tenantId, int $payoutId, string $idempotencyKey, string $reason, ?int $actorId, ?string $actorType): Payout
    {
        return $this->runPayoutAction($tenantId, $payoutId, $idempotencyKey, PayoutEventType::OUTCOME_UNKNOWN, $actorId, $actorType,
            ['reason' => $reason], function (Payout $payout) use ($reason): Payout {
                $this->assertPayoutStatus($payout, [PayoutStatus::PROCESSING, PayoutStatus::PENDING], 'marked outcome unknown');
                if (! $payout->requiresOutcomeEvidence()) {
                    throw new PayoutRecoveryConflictException(__('settlementpayout::app.errors.no-unresolved-transfer'));
                }

                $payout->status = PayoutStatus::OUTCOME_UNKNOWN;
                $payout->failure_reason = $this->sanitizeText($reason);
                $payout->save();

                return $payout;
            });
    }

    public function verifyEvidence(PayoutEvidenceData $data): Payout
    {
        // These submitted identifiers stay out of the action journal.
        $payload = [$data->outcome->value, $data->evidenceReference, $data->bankAccountReference, $data->bankTransactionId,
            $data->amount, $data->currencyId, $data->destinationReference, $data->transferredAt];

        try {
            return $this->runPayoutAction($data->tenantId, $data->payoutId, $data->idempotencyKey, PayoutEventType::EVIDENCE_VERIFIED,
                $data->actorId, $data->actorType, ['outcome' => $data->outcome->key()], function (Payout $payout) use ($data): Payout {
                    $this->assertPayoutStatus($payout, [PayoutStatus::PENDING, PayoutStatus::PROCESSING, PayoutStatus::OUTCOME_UNKNOWN,
                        PayoutStatus::HELD, PayoutStatus::FAILED, PayoutStatus::CANCELLED], 'reviewed');
                    if (! $payout->requiresOutcomeEvidence()) {
                        throw new PayoutRecoveryConflictException(__('settlementpayout::app.errors.no-unresolved-transfer'));
                    }
                    if ($payout->processing_actor_id === $data->actorId) {
                        throw new PayoutRecoveryConflictException(__('settlementpayout::app.errors.independent-reviewer-required'));
                    }

                    $bankAccount = $this->canonicalBankAccount($data->bankAccountReference);
                    $reference = trim($data->evidenceReference);
                    if ($reference === '' || ($payout->processing_bank_fingerprint !== null
                        && ! $this->matchesPrivateDigest($payout->processing_bank_fingerprint, [$bankAccount]))) {
                        throw new PayoutRecoveryConflictException(__('settlementpayout::app.errors.transfer-evidence-mismatch'));
                    }

                    $terms = $data->outcome === PayoutEvidenceOutcome::PAID ? $this->verifiedPaidTerms($payout, $data) : [];
                    $now = now();
                    $this->payouts->recordTransferEvidence($payout, $terms + [
                        'outcome' => $data->outcome,
                        'evidence_reference' => $reference,
                        'evidence_identity' => $this->digest([strtoupper($reference)]),
                        'bank_account_fingerprint' => $this->privateDigest([$bankAccount]),
                        'verified_by_id' => $data->actorId,
                        'verified_by_type' => $data->actorType,
                        'verified_at' => $now,
                    ]);

                    $payout->evidence_outcome = $data->outcome;
                    $payout->evidence_verified_at = $now;
                    $payout->evidence_verified_by_id = $data->actorId;
                    // Legacy retry can leave an unresolved transfer in PENDING.
                    if ($payout->status === PayoutStatus::PENDING && $data->outcome === PayoutEvidenceOutcome::PAID) {
                        $payout->status = PayoutStatus::OUTCOME_UNKNOWN;
                    }
                    $payout->save();

                    return $payout;
                }, $payload);
        } catch (UniqueConstraintViolationException) {
            throw new PayoutRecoveryConflictException(__('settlementpayout::app.errors.duplicate-bank-evidence'));
        }
    }

    public function recordPaid(ManualPayoutData $data): Payout
    {
        return $this->runPayoutAction($data->tenantId, $data->payoutId, $data->idempotencyKey, PayoutEventType::PAID,
            $data->actorId, $data->actorType, ['note' => $data->note], function (Payout $payout) use ($data): Payout {
                $this->assertPayoutStatus($payout, [PayoutStatus::PROCESSING, PayoutStatus::OUTCOME_UNKNOWN, PayoutStatus::FAILED], 'marked paid');
                $evidence = $this->payouts->transferEvidence($payout);
                if ($evidence === null || $evidence->outcome !== PayoutEvidenceOutcome::PAID
                    || $payout->evidence_outcome !== PayoutEvidenceOutcome::PAID
                    || $evidence->destination_fingerprint !== $payout->destination_fingerprint
                    || (int) $evidence->currency_id !== (int) $payout->currency_id
                    || SettlementMath::cmp((string) $evidence->amount, (string) $payout->amount) !== 0) {
                    throw new PayoutRecoveryConflictException(__('settlementpayout::app.errors.reviewed-evidence-required'));
                }
                if ((int) $evidence->verified_by_id === $data->actorId) {
                    throw new PayoutRecoveryConflictException(__('settlementpayout::app.errors.independent-recorder-required'));
                }
                $statement = $this->assertPayoutStatementIntegrity($payout);
                $this->assertCurrentAttempt($payout, $statement);
                $this->assertPayoutAvailability($payout, $statement, $evidence->transferred_at);

                $payout->transfer_reference = $evidence->transfer_reference;
                $payout->transferred_at = $evidence->transferred_at;
                $payout->note = $this->sanitizeText($data->note);
                $payout->status = PayoutStatus::PAID;
                $payout->paid_at = now();
                $payout->save();

                $statement->status = SettlementStatus::PAID;
                $statement->paid_at = now();
                $statement->save();

                return $payout;
            });
    }

    public function fail(int $tenantId, int $payoutId, string $idempotencyKey, ?string $code, ?string $reason, ?int $actorId, ?string $actorType): Payout
    {
        return $this->runPayoutAction($tenantId, $payoutId, $idempotencyKey, PayoutEventType::FAILED, $actorId, $actorType,
            ['code' => $code, 'reason' => $reason], function (Payout $payout) use ($code, $reason, $actorId): Payout {
                $this->assertPayoutStatus($payout, [PayoutStatus::PROCESSING, PayoutStatus::OUTCOME_UNKNOWN], 'failed');
                $this->assertNoTransfer($payout, $actorId);
                $payout->status = PayoutStatus::FAILED;
                $payout->failure_code = $this->sanitizeText($code);
                $payout->failure_reason = $this->sanitizeText($reason);
                $payout->failed_at = now();
                $payout->save();

                return $payout;
            });
    }

    public function retry(int $tenantId, int $payoutId, string $idempotencyKey, ?int $actorId, ?string $actorType): Payout
    {
        return $this->runPayoutAction($tenantId, $payoutId, $idempotencyKey, PayoutEventType::RETRIED, $actorId, $actorType, [],
            function (Payout $payout) use ($actorId): Payout {
                $this->assertPayoutStatus($payout, [PayoutStatus::FAILED], 'retried');
                $this->assertNoTransfer($payout, $actorId);
                $payout->status = PayoutStatus::PENDING;
                $payout->failure_code = null;
                $payout->failure_reason = null;
                $payout->save();

                return $payout;
            });
    }

    public function hold(int $tenantId, int $payoutId, string $reason, string $idempotencyKey, ?int $actorId, ?string $actorType): Payout
    {
        return $this->applyHold($tenantId, $payoutId, $reason, $idempotencyKey, $actorId, $actorType, false);
    }

    private function applyHold(int $tenantId, int $payoutId, string $reason, string $idempotencyKey, ?int $actorId, ?string $actorType, bool $platform): Payout
    {
        return $this->runPayoutAction($tenantId, $payoutId, $idempotencyKey, PayoutEventType::HELD, $actorId, $actorType,
            ['reason' => $reason, 'platform' => $platform], function (Payout $payout) use ($reason, $actorId, $actorType, $platform): Payout {
                if (! ($platform && $payout->holdOriginLabel() === 'tenant')) {
                    $this->assertPayoutStatus($payout, [PayoutStatus::PENDING, PayoutStatus::PROCESSING, PayoutStatus::OUTCOME_UNKNOWN], 'held');
                }
                $payout->status = PayoutStatus::HELD;
                $payout->hold_origin = $platform ? Payout::HOLD_PLATFORM : Payout::HOLD_TENANT;
                $payout->hold_reason = $this->sanitizeText($reason);
                $payout->held_at = now();
                $payout->held_by_id = $actorId;
                $payout->held_by_type = $actorType;
                $payout->save();

                return $payout;
            });
    }

    public function release(int $tenantId, int $payoutId, string $idempotencyKey, ?int $actorId, ?string $actorType): Payout
    {
        return $this->releaseHold($tenantId, $payoutId, $idempotencyKey, $actorId, $actorType, false);
    }

    private function releaseHold(int $tenantId, int $payoutId, string $idempotencyKey, ?int $actorId, ?string $actorType, bool $platform): Payout
    {
        return $this->runPayoutAction($tenantId, $payoutId, $idempotencyKey, PayoutEventType::RELEASED, $actorId, $actorType,
            ['platform' => $platform], function (Payout $payout) use ($platform): Payout {
                $this->assertPayoutStatus($payout, [PayoutStatus::HELD], 'released');
                if (! $platform) {
                    $this->assertNoPlatformHold($payout);
                }
                $payout->status = $payout->transfer_cycle > 0 ? PayoutStatus::OUTCOME_UNKNOWN : PayoutStatus::PENDING;
                $payout->save();

                return $payout;
            });
    }

    public function cancel(int $tenantId, int $payoutId, string $idempotencyKey, ?string $reason, ?int $actorId, ?string $actorType): Payout
    {
        return $this->runPayoutAction($tenantId, $payoutId, $idempotencyKey, PayoutEventType::CANCELLED, $actorId, $actorType,
            ['reason' => $reason], function (Payout $payout) use ($reason, $actorId): Payout {
                $this->assertNoPlatformHold($payout);
                if ($payout->status->isTerminal()) {
                    throw InvalidPayoutTransitionException::make($payout->status, 'cancelled');
                }
                $this->assertNoTransfer($payout, $actorId);

                $payout->status = PayoutStatus::CANCELLED;
                $payout->cancelled_at = now();
                $payout->note = $this->sanitizeText($reason);
                $payout->save();

                return $payout;
            });
    }

    public function recover(PayoutRecoveryData $data): Payout
    {
        return $this->runPayoutAction($data->tenantId, $data->payoutId, $data->idempotencyKey, PayoutEventType::RECOVERED,
            $data->actorId, $data->actorType, ['reason' => $data->reason, 'vendor_payout_account_id' => $data->vendorPayoutAccountId],
            function (Payout $cancelled, string $key) use ($data): Payout {
                $this->assertPayoutStatus($cancelled, [PayoutStatus::CANCELLED], 'recovered');
                $this->assertNoTransfer($cancelled, $data->actorId);
                $this->assertResolvedPredecessors($cancelled, $data->actorId);
                if ($this->payouts->findReplacement($data->tenantId, $cancelled->id) !== null) {
                    throw new PayoutRecoveryConflictException(__('settlementpayout::app.errors.recovery-already-recorded'));
                }
                $statement = $this->assertPayoutStatementIntegrity($cancelled);
                $this->assertCurrentAttempt($cancelled, $statement);
                $account = $this->approvalAccount($statement, $data->vendorPayoutAccountId);
                $this->balances->assertPayable($statement);

                return $this->createPayout($statement, $account, $key, $cancelled);
            });
    }

    public function holdForAdmin(int $payoutId, string $reason, string $idempotencyKey, ?int $actorId, ?string $actorType): Payout
    {
        $payout = $this->payouts->findAny($payoutId);
        abort_if($payout === null, 404, __('settlementpayout::app.errors.payout-not-found'));

        $updated = $this->applyHold((int) $payout->tenant_id, $payoutId, $reason, $idempotencyKey, $actorId, $actorType, true);

        return $this->payouts->loadAdminReferences($updated);
    }

    public function releaseForAdmin(int $payoutId, string $idempotencyKey, ?int $actorId, ?string $actorType): Payout
    {
        $payout = $this->payouts->findAny($payoutId);
        abort_if($payout === null, 404, __('settlementpayout::app.errors.payout-not-found'));

        $updated = $this->releaseHold((int) $payout->tenant_id, $payoutId, $idempotencyKey, $actorId, $actorType, true);

        return $this->payouts->loadAdminReferences($updated);
    }

    // --- Admin ops -----------------------------------------------------

    public function findSettlementForAdmin(int $settlementId): Settlement
    {
        $statement = $this->settlements->findForAdmin($settlementId, ['vendor.translations', 'currency']);
        if ($statement === null) {
            abort(404, __('settlementpayout::app.errors.settlement-not-found'));
        }

        $summary = [];
        foreach (SettlementLineType::cases() as $type) {
            $summary[$type->value] = [
                'line_type' => $type->value,
                'line_type_label' => $type->label(),
                'amount' => '0.00',
            ];
        }

        $count = 0;
        foreach ($this->lines->amountsForSettlement((int) $statement->tenant_id, $settlementId) as $line) {
            $type = $line->line_type->value;
            $summary[$type]['amount'] = bcadd($summary[$type]['amount'], (string) $line->amount, 2);
            $count++;
        }
        $statement->setAttribute('lines_count', $count);
        $statement->setAttribute('lines_summary', array_values($summary));

        return $statement;
    }

    public function listSettlementLinesForAdmin(int $settlementId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->statementLines($this->settlements->findForAdmin($settlementId), $filters, $perPage);
    }

    public function listSettlementLines(int $tenantId, int $settlementId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->statementLines($this->findSettlement($tenantId, $settlementId), $filters, $perPage);
    }

    private function statementLines(?Settlement $statement, array $filters, int $perPage): LengthAwarePaginator
    {
        abort_if($statement === null, 404, __('settlementpayout::app.errors.settlement-not-found'));

        return $this->lines->listForSettlement((int) $statement->tenant_id, (int) $statement->vendor_id, (int) $statement->currency_id,
            (int) $statement->id, $filters, $perPage);
    }

    public function listAllSettlements(array $filters = [], int $perPage = 15, array $with = [])
    {
        return $this->settlements->listAll($filters, $perPage, $with);
    }

    public function listAllPayouts(array $filters = [], int $perPage = 15, array $with = [])
    {
        return $this->payouts->listAll($filters, $perPage, $with);
    }

    // --- Vendor (read-only, dual-scoped) -------------------------------

    public function listSettlementsForVendor(int $tenantId, int $vendorId, array $filters = [], int $perPage = 15, array $with = [])
    {
        $this->assertApprovedRelationship($tenantId, $vendorId);

        return $this->settlements->listScopedForVendor($tenantId, $vendorId, $filters, $perPage, $with);
    }

    public function findSettlementForVendor(int $tenantId, int $vendorId, int $settlementId, array $with = []): ?Settlement
    {
        $this->assertApprovedRelationship($tenantId, $vendorId);

        return $this->settlements->findScopedForVendor($tenantId, $vendorId, $settlementId, $with);
    }

    public function listSettlementLinesForVendor(int $tenantId, int $vendorId, int $settlementId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->statementLines($this->findSettlementForVendor($tenantId, $vendorId, $settlementId), $filters, $perPage);
    }

    public function listPayoutsForVendor(int $tenantId, int $vendorId, array $filters = [], int $perPage = 15, array $with = [])
    {
        $this->assertApprovedRelationship($tenantId, $vendorId);

        return $this->payouts->listScopedForVendor($tenantId, $vendorId, $filters, $perPage, $with);
    }

    public function findPayoutForVendor(int $tenantId, int $vendorId, int $payoutId, array $with = []): ?Payout
    {
        $this->assertApprovedRelationship($tenantId, $vendorId);

        return $this->payouts->findScopedForVendor($tenantId, $vendorId, $payoutId, $with);
    }

    /**
     * Require an approved tenant_vendors link for vendor-surface reads.
     */
    private function assertApprovedRelationship(int $tenantId, int $vendorId): void
    {
        $approved = DB::table('tenant_vendors')
            ->where('tenant_id', $tenantId)
            ->where('vendor_id', $vendorId)
            ->where('status', 2)
            ->exists();

        if (! $approved) {
            abort(404, __('settlementpayout::app.errors.settlement-not-found'));
        }
    }

    // --- Helpers -------------------------------------------------------

    private function runPayoutAction(
        int $tenantId, int $payoutId, string $idempotencyKey, PayoutEventType $type,
        ?int $actorId, ?string $actorType, array $metadata, \Closure $mutate, ?array $fingerprintedInput = null,
    ): Payout {
        return DB::transaction(function () use (
            $tenantId, $payoutId, $idempotencyKey, $type, $actorId, $actorType, $metadata, $mutate, $fingerprintedInput
        ): Payout {
            $this->settlements->lockTenant($tenantId);
            $payout = $this->payouts->lockScoped($tenantId, $payoutId);
            abort_if($payout === null, 404, __('settlementpayout::app.errors.payout-not-found'));

            [$key, $fingerprints] = $this->actionIdentity(
                $tenantId, $idempotencyKey, $type, $payoutId, $actorId, $actorType, $fingerprintedInput ?? $metadata,
            );
            if ($replay = $this->replayAction($tenantId, $key, $fingerprints)) {
                return $replay;
            }

            $result = $mutate($payout, $key);
            $this->recordEvent($result, $type, $key, $metadata + [
                'target_id' => $payoutId,
                'transfer_cycle' => $payout->transfer_cycle,
                'request_fingerprint' => $fingerprints[0],
                'actor_id' => $actorId,
                'actor_type' => $actorType,
            ]);

            return $result;
        }, 3);
    }

    private function actionIdentity(
        int $tenantId, string $key, PayoutEventType $type, int $target, ?int $actorId, ?string $actorType, array $input,
    ): array {
        if ($key === '') {
            throw new PayoutRecoveryConflictException(__('settlementpayout::app.errors.idempotency-key-required'));
        }

        return [
            'payout-action:'.$this->digest([$tenantId, $key]),
            array_map(fn (string $secret): string => $this->privateDigest([$type->value, $target, $actorId, $actorType, $input], $secret),
                app('encrypter')->getAllKeys()),
        ];
    }

    private function replayAction(int $tenantId, string $key, array $fingerprints): ?Payout
    {
        $event = $this->events->findByIdempotencyKey($key);
        if ($event === null) {
            return null;
        }
        $payout = $this->payouts->findScoped($tenantId, (int) $event->payout_id);
        if ((int) $event->tenant_id !== $tenantId || $payout === null || ! in_array($event->payload['request_fingerprint'] ?? '', $fingerprints, true)) {
            throw new PayoutRecoveryConflictException(__('settlementpayout::app.errors.idempotency-key-conflict'));
        }

        return $payout->setAttribute('action_replayed', true);
    }

    private function assertPayoutStatus(Payout $payout, array $allowed, string $action): void
    {
        if (! in_array($payout->status, $allowed, true)) {
            throw InvalidPayoutTransitionException::make($payout->status, $action);
        }
    }

    private function assertNoPlatformHold(Payout $payout): void
    {
        if ($payout->holdOriginLabel() === 'platform') {
            throw new PayoutRecoveryConflictException(__('settlementpayout::app.errors.platform-hold'));
        }
    }

    private function assertNoTransfer(Payout $payout, ?int $actorId): void
    {
        if ($payout->paid_at !== null || $payout->transferred_at !== null || $payout->transfer_reference !== null
            || $payout->provider_reference !== null || $payout->proof_reference !== null) {
            throw new PayoutRecoveryConflictException(__('settlementpayout::app.errors.reviewed-evidence-required'));
        }
        if ($payout->transfer_cycle === 0) {
            return;
        }
        $evidence = $this->payouts->transferEvidence($payout);
        if ($payout->evidence_outcome !== PayoutEvidenceOutcome::NOT_EXECUTED || $evidence?->outcome !== PayoutEvidenceOutcome::NOT_EXECUTED) {
            throw new PayoutRecoveryConflictException(__('settlementpayout::app.errors.reviewed-evidence-required'));
        }
        if ($payout->processing_actor_id === null && (int) $evidence->verified_by_id === $actorId) {
            throw new PayoutRecoveryConflictException(__('settlementpayout::app.errors.legacy-independent-operator-required'));
        }
    }

    private function assertResolvedPredecessors(Payout $payout, ?int $actorId): void
    {
        while ($payout->replaces_payout_id !== null) {
            $previous = $this->payouts->lockScoped((int) $payout->tenant_id, $payout->replaces_payout_id);
            if ($previous === null || $previous->status !== PayoutStatus::CANCELLED
                || (int) $previous->settlement_id !== (int) $payout->settlement_id
                || (int) $previous->vendor_id !== (int) $payout->vendor_id
                || $previous->attempt_number !== $payout->attempt_number - 1) {
                throw new PayoutRecoveryConflictException(__('settlementpayout::app.errors.predecessor-review-required'));
            }

            $this->assertNoTransfer($previous, $actorId);
            $payout = $previous;
        }
    }

    private function verifiedPaidTerms(Payout $payout, PayoutEvidenceData $data): array
    {
        $transaction = strtoupper(trim((string) $data->bankTransactionId));
        if ($payout->status === PayoutStatus::CANCELLED || $payout->destination_fingerprint === null
            || $data->destinationReference === null || $data->transferredAt === null || $data->amount === null
            || (int) $payout->currency_id !== $data->currencyId
            || ! $this->matchesDestination($payout, $data->destinationReference)
            || preg_match('/\A\d{1,10}(\.\d{1,2})?\z/D', $data->amount) !== 1
            || SettlementMath::cmp((string) $payout->amount, $data->amount) !== 0
            || preg_match('/\A[A-Z0-9][A-Z0-9._:\/-]{0,127}\z/D', $transaction) !== 1) {
            throw new PayoutRecoveryConflictException(__('settlementpayout::app.errors.transfer-evidence-mismatch'));
        }

        $transferredAt = CarbonImmutable::parse($data->transferredAt, 'UTC')->utc();
        if ($transferredAt->isFuture() || ($payout->processing_at !== null && $transferredAt->lt($payout->processing_at))) {
            throw new PayoutRecoveryConflictException(__('settlementpayout::app.errors.transfer-evidence-mismatch'));
        }
        $statement = $this->assertPayoutStatementIntegrity($payout);
        $this->assertCurrentAttempt($payout, $statement);
        $this->assertPayoutAvailability($payout, $statement, $transferredAt);
        if ($this->payouts->legacyPaidReferenceExists($transaction)) {
            throw DuplicatePayoutReferenceException::forReference($transaction);
        }

        return [
            'transfer_identity' => PayoutBankIdentity::transfer($transaction),
            'transfer_reference' => $transaction,
            'amount' => $data->amount,
            'currency_id' => $data->currencyId,
            'destination_fingerprint' => $payout->destination_fingerprint,
            'transferred_at' => $transferredAt,
        ];
    }

    private function createPayout(Settlement $statement, VendorPayoutAccount $account, string $key, ?Payout $predecessor = null): Payout
    {
        $destination = trim((string) $account->external_account_reference);
        if ($destination === '') {
            throw IneligibleApprovalException::reason(__('settlementpayout::app.errors.account-not-verified'));
        }

        return Payout::create([
            'tenant_id' => $statement->tenant_id,
            'vendor_id' => $statement->vendor_id,
            'settlement_id' => $statement->id,
            'payout_number' => $this->nextPayoutNumber($statement->tenant_id),
            'vendor_payout_account_id' => (int) $account->id,
            'currency_id' => $statement->currency_id,
            'destination_snapshot' => $this->maskDestination($account),
            'destination_verification_version' => $account->verification_version,
            'destination_fingerprint' => $this->privateDigest([(int) $account->id, $account->verification_version, $destination]),
            'idempotency_key' => $key,
            'available_at' => $predecessor?->available_at ?? $this->resolvePayoutAvailability($statement),
            'amount' => SettlementMath::normalizeScale($statement->net_amount),
            'provider' => (string) $account->provider,
            'status' => PayoutStatus::PENDING,
            'attempt_number' => ($predecessor?->attempt_number ?? 0) + 1,
            'replaces_payout_id' => $predecessor?->id,
        ]);
    }

    private function digest(array $value): string
    {
        return hash('sha256', json_encode($value, JSON_THROW_ON_ERROR));
    }

    private function privateDigest(array $value, ?string $key = null): string
    {
        return PayoutBankIdentity::fingerprint($value, $key);
    }

    private function canonicalBankAccount(string $reference): string
    {
        $account = strtoupper(trim($reference));
        if (preg_match('/\A[A-Z0-9][A-Z0-9._:\/-]{0,127}\z/D', $account) !== 1) {
            throw new PayoutRecoveryConflictException(__('settlementpayout::app.errors.bank-account-required'));
        }

        return $account;
    }

    private function matchesDestination(Payout $payout, string $reference): bool
    {
        return $payout->destination_fingerprint !== null && $this->matchesPrivateDigest(
            $payout->destination_fingerprint,
            [(int) $payout->vendor_payout_account_id, $payout->destination_verification_version, trim($reference)],
        );
    }

    private function matchesPrivateDigest(string $fingerprint, array $value): bool
    {
        return PayoutBankIdentity::matches($fingerprint, $value);
    }

    private function assertApprovalTerms(Settlement $statement): void
    {
        if ($statement->balance_rolled_forward_at !== null || $this->lines->carryConsumed((int) $statement->tenant_id, (int) $statement->id)) {
            throw IneligibleApprovalException::reason(__('settlementpayout::app.errors.balance-carried'));
        }
        if (SettlementMath::isNegative($statement->net_amount) || SettlementMath::isZero($statement->net_amount)) {
            throw IneligibleApprovalException::reason(
                __('settlementpayout::app.errors.non-positive-amount')
            );
        }

        $setting = $this->settings->findForRelationship((int) $statement->tenant_id, (int) $statement->vendor_id);
        if ($setting === null || (int) $setting->is_enabled !== 1) {
            throw IneligibleApprovalException::reason(
                __('settlementpayout::app.errors.unapproved-relationship')
            );
        }

        $snapshot = $this->frozenPayoutTerms($statement);
        $configuredCurrency = (int) ($snapshot['currency_id'] ?? $setting->currency_id);
        if ($configuredCurrency !== (int) $statement->currency_id) {
            throw IneligibleApprovalException::reason(
                __('settlementpayout::app.errors.currency-mismatch')
            );
        }

        $minimum = SettlementMath::normalizeScale((string) ($snapshot['minimum_payout_amount'] ?? $setting->minimum_payout_amount ?? '0.00'));
        if (SettlementMath::cmp((string) $statement->net_amount, $minimum) < 0) {
            throw IneligibleApprovalException::reason(
                __('settlementpayout::app.errors.minimum-not-met')
            );
        }

        $this->assertTransferRelationship((int) $statement->tenant_id, (int) $statement->vendor_id);

        $this->assertStatementIntegrity($statement);
    }

    private function assertTransferRelationship(int $tenantId, int $vendorId): void
    {
        $withinTransaction = DB::transactionLevel() > 0;
        $vendor = DB::table('vendors')->where('id', $vendorId)
            ->when($withinTransaction, fn ($query) => $query->lockForUpdate())->first(['is_active']);
        $link = DB::table('tenant_vendors')->where('tenant_id', $tenantId)->where('vendor_id', $vendorId)
            ->when($withinTransaction, fn ($query) => $query->lockForUpdate())->first(['status']);
        if ((int) ($vendor->is_active ?? 0) !== 1 || (int) ($link->status ?? 0) !== 2) {
            throw IneligibleApprovalException::reason(__('settlementpayout::app.errors.unapproved-relationship'));
        }
    }

    private function approvalAccount(Settlement $statement, int $payoutAccountId): VendorPayoutAccount
    {
        $this->assertApprovalTerms($statement);
        // Verified same-scope payout account.
        try {
            $account = $this->payoutAccounts->lockOneByTenantId($statement->tenant_id, $payoutAccountId);
        } catch (\Exception) {
            throw IneligibleApprovalException::reason(
                __('settlementpayout::app.errors.account-not-found')
            );
        }
        if ($account === null || (int) $account->vendor_id !== $statement->vendor_id || ! $account->hasCurrentVerification()) {
            throw IneligibleApprovalException::reason(
                __('settlementpayout::app.errors.account-not-verified')
            );
        }

        return $account;
    }

    private function assertStatementIntegrity(Settlement $statement): void
    {
        // Checksum revalidation.
        $lines = $statement->lines()->orderBy('source_event_key')->get();
        $lineNet = '0.00';
        $lineGross = '0.00';
        $lineCommission = '0.00';
        foreach ($lines as $line) {
            $amount = (string) $line->amount;
            $invalid = (int) $line->tenant_id !== (int) $statement->tenant_id
                || (int) $line->vendor_id !== (int) $statement->vendor_id
                || (int) $line->currency_id !== (int) $statement->currency_id
                || ($line->line_type === SettlementLineType::SALE && SettlementMath::cmp($amount, '0') < 0)
                || ($line->line_type === SettlementLineType::REFUND && SettlementMath::cmp($amount, '0') > 0)
                || ($line->line_type === SettlementLineType::PAYOUT_RETURN && SettlementMath::cmp($amount, '0') <= 0)
                || ($line->source_type === 'commission_reversal' && SettlementMath::cmp($amount, '0') < 0)
                || ($line->line_type === SettlementLineType::COMMISSION && SettlementMath::cmp($amount, '0') > 0
                    && $line->source_type !== 'commission_reversal');
            if ($invalid) {
                throw IneligibleApprovalException::reason(__('settlementpayout::app.errors.financial-review-required'));
            }
            $lineNet = SettlementMath::add($lineNet, $amount);
            if ($line->line_type === SettlementLineType::SALE) {
                $lineGross = SettlementMath::add($lineGross, $amount);
            }
            if ($line->source_type === 'commission') {
                $lineCommission = SettlementMath::add($lineCommission, bcmul($amount, '-1', 2));
            }
        }
        if (SettlementMath::cmp($lineNet, (string) $statement->net_amount) !== 0
            || SettlementMath::cmp($lineGross, (string) $statement->gross_amount) !== 0
            || SettlementMath::cmp($lineCommission, (string) $statement->commission_amount) !== 0) {
            throw IneligibleApprovalException::reason(__('settlementpayout::app.errors.financial-review-required'));
        }
        $hashLines = $lines->map(fn ($l) => [
            'source_event_key' => $l->source_event_key,
            'line_type' => $l->line_type?->value,
            'amount' => (string) $l->amount,
        ])->all();
        $recomputed = SourceEventKeyBuilder::calculationHash($hashLines);
        if ($statement->calculation_hash === null || $recomputed !== $statement->calculation_hash) {
            throw IneligibleApprovalException::reason(
                __('settlementpayout::app.errors.checksum-mismatch')
            );
        }
        if (! $this->reconciliation->matchesSourceManifest($statement, $lines)) {
            throw IneligibleApprovalException::reason(__('settlementpayout::app.errors.financial-review-required'));
        }

    }

    private function assertPayoutStatementIntegrity(Payout $payout): Settlement
    {
        $statement = $this->settlements->findScoped((int) $payout->tenant_id, (int) $payout->settlement_id);
        if ($statement === null || (int) $statement->vendor_id !== (int) $payout->vendor_id
            || (int) $statement->currency_id !== (int) $payout->currency_id
            || SettlementMath::cmp((string) $statement->net_amount, (string) $payout->amount) !== 0
            || $this->lines->carryConsumed((int) $payout->tenant_id, (int) $statement->id)) {
            throw IneligibleApprovalException::reason(__('settlementpayout::app.errors.financial-review-required'));
        }
        $this->assertStatementIntegrity($statement);

        return $statement;
    }

    private function resolvePayoutAvailability(Settlement $statement): ?CarbonImmutable
    {
        $snapshot = $this->frozenPayoutTerms($statement);
        $setting = isset($snapshot['payout_delay_days']) ? null : $this->settings->findForRelationship(
            (int) $statement->tenant_id, (int) $statement->vendor_id);
        $days = max(0, (int) ($snapshot['payout_delay_days'] ?? $setting?->payout_delay_days ?? 0));
        if ($days === 0) {
            return null;
        }

        $timezone = $snapshot['timezone'] ?? $setting?->timezone ?? 'UTC';

        return $statement->period_end->toImmutable()->setTimezone($timezone)->addDays($days)->utc();
    }

    private function frozenPayoutTerms(Settlement $statement): array
    {
        $snapshot = $statement->settings_snapshot ?? [];

        // Some historical manual closes recorded settings for a different currency.
        return (int) ($snapshot['currency_id'] ?? 0) === (int) $statement->currency_id ? $snapshot : [];
    }

    private function assertCurrentAttempt(Payout $payout, Settlement $statement): void
    {
        if ($statement->status !== SettlementStatus::PAYOUT_PENDING
            || $this->payouts->findForSettlement((int) $payout->tenant_id, (int) $statement->id)?->id !== $payout->id) {
            throw new PayoutRecoveryConflictException(__('settlementpayout::app.errors.not-current-payout'));
        }
    }

    private function assertPayoutAvailability(Payout $payout, Settlement $statement, CarbonImmutable $at): void
    {
        $availableAt = $payout->available_at ?? $this->resolvePayoutAvailability($statement);
        if ($availableAt !== null && $at->lt($availableAt)) {
            throw new PayoutNotAvailableException(__('settlementpayout::app.errors.payout-not-available', [
                'available_at' => $availableAt->utc()->toIso8601String(),
            ]));
        }
    }

    private function assertPayoutAccountStillVerified(Payout $payout): void
    {
        try {
            $account = $this->payoutAccounts->lockOneByTenantId(
                (int) $payout->tenant_id,
                (int) $payout->vendor_payout_account_id,
            );
        } catch (\Exception) {
            throw IneligibleApprovalException::reason(
                __('settlementpayout::app.errors.account-not-found')
            );
        }

        if (! $this->destinationMatchesAccount($payout, $account)) {
            throw IneligibleApprovalException::reason(__('settlementpayout::app.errors.destination-review-required'));
        }
    }

    private function destinationMatchesAccount(Payout $payout, VendorPayoutAccount $account): bool
    {
        return (int) $account->vendor_id === (int) $payout->vendor_id
            && $account->hasCurrentVerification()
            && $payout->destination_verification_version === $account->verification_version
            && $payout->provider === $account->provider
            && $this->matchesDestination($payout, (string) $account->external_account_reference);
    }

    private function recordEvent(Payout $payout, PayoutEventType $type, string $idempotencyKey, array $metadata): void
    {
        PayoutEvent::create([
            'tenant_id' => $payout->tenant_id,
            'payout_id' => $payout->id,
            'event_type' => $type,
            'occurred_at' => now(),
            'payload' => $this->sanitizeMetadata($metadata),
            'processing_status' => PayoutEventProcessingStatus::PROCESSED,
            'processed_at' => now(),
            'idempotency_key' => $idempotencyKey,
        ]);
    }

    /**
     * Mask a payout account into an immutable destination snapshot that
     * contains no secrets — only provider, holder label, and masked reference.
     */
    private function maskDestination(mixed $account): array
    {
        $reference = (string) ($account->external_account_reference ?? '');
        $masked = strlen($reference) > 4
            ? str_repeat('*', strlen($reference) - 4).substr($reference, -4)
            : '****';

        return [
            'provider' => (string) $account->provider,
            'holder' => '****',
            'reference' => $masked,
        ];
    }

    private function nextPayoutNumber(int $tenantId): string
    {
        $prefix = (string) config('settlementpayout.numbers.payout_prefix', 'PAY-');
        $latest = Payout::where('tenant_id', $tenantId)
            ->whereNotNull('payout_number')
            ->orderByDesc('id')
            ->value('payout_number');
        $next = $latest === null ? 1 : ((int) ltrim((string) str_replace($prefix, '', $latest), '0') + 1);

        return $prefix.str_pad((string) $next, 8, '0', STR_PAD_LEFT);
    }

    private function sanitizeText(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return mb_substr(trim($value), 0, 65000);
    }

    private function sanitizeMetadata(array $metadata): array
    {
        // Strip anything that looks like a secret key from event payloads.
        $clean = [];
        foreach ($metadata as $k => $v) {
            if (is_string($k) && preg_match('/(secret|password|token|credential|iban|account_number)/i', $k)) {
                continue;
            }
            $clean[$k] = is_scalar($v) || $v === null ? $v : null;
        }

        return $clean;
    }
}
