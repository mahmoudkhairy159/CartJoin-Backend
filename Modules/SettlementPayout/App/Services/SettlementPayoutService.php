<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Modules\Commission\App\Contracts\CommissionServiceInterface;
use Modules\Commission\App\DTOs\CommissionAdjustmentData;
use Modules\Commission\App\Enums\CommissionAdjustmentType;
use Modules\SettlementPayout\App\Contracts\MerchantStatementReconciliationInterface;
use Modules\Commission\App\Models\CommissionAdjustment;
use Modules\SettlementPayout\App\Contracts\SettlementLineRepositoryInterface;
use Modules\SettlementPayout\App\Contracts\SettlementPayoutServiceInterface;
use Modules\SettlementPayout\App\Contracts\SettlementRepositoryInterface;
use Modules\SettlementPayout\App\DTOs\ManualPayoutData;
use Modules\SettlementPayout\App\DTOs\PayoutRecoveryData;
use Modules\SettlementPayout\App\DTOs\SettlementApprovalData;
use Modules\SettlementPayout\App\Enums\PayoutEventProcessingStatus;
use Modules\SettlementPayout\App\Enums\PayoutEventType;
use Modules\SettlementPayout\App\Enums\PayoutStatus;
use Modules\SettlementPayout\App\Enums\SettlementLineType;
use Modules\SettlementPayout\App\Enums\SettlementStatus;
use Modules\SettlementPayout\App\Exceptions\DuplicatePayoutReferenceException;
use Modules\SettlementPayout\App\Exceptions\IneligibleApprovalException;
use Modules\SettlementPayout\App\Exceptions\InvalidPayoutTransitionException;
use Modules\SettlementPayout\App\Exceptions\InvalidSettlementTransitionException;
use Modules\SettlementPayout\App\Exceptions\PayoutNotAvailableException;
use Modules\SettlementPayout\App\Exceptions\PayoutRecoveryConflictException;
use Modules\SettlementPayout\App\Models\Payout;
use Modules\SettlementPayout\App\Models\PayoutEvent;
use Modules\SettlementPayout\App\Models\Settlement;
use Modules\SettlementPayout\App\Repositories\PayoutEventRepository;
use Modules\SettlementPayout\App\Repositories\PayoutRepository;
use Modules\SettlementPayout\App\Repositories\TenantVendorSettlementSettingRepository;
use Modules\SettlementPayout\App\Support\SettlementMath;
use Modules\SettlementPayout\App\Support\SourceEventKeyBuilder;
use Modules\Vendor\App\Contracts\VendorPayoutAccountServiceInterface;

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
        private readonly PayoutRepository $payouts,
        private readonly PayoutEventRepository $events,
        private readonly TenantVendorSettlementSettingRepository $settings,
        private readonly VendorPayoutAccountServiceInterface $payoutAccounts,
        private readonly CommissionServiceInterface $commission,
        private readonly SettlementLineRepositoryInterface $lines,
        private readonly MerchantStatementReconciliationInterface $reconciliation,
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
        return $this->payouts->findScoped($tenantId, $payoutId, $with);
    }

    // --- Review & approval ---------------------------------------------

    public function approve(SettlementApprovalData $data): Payout
    {
        return DB::transaction(function () use ($data): Payout {
            $this->settlements->lockTenant($data->tenantId);
            $statement = $this->settlements->lockScoped(
                tenantId: $data->tenantId,
                id: $data->settlementId,
            );

            if ($statement === null) {
                throw IneligibleApprovalException::reason(
                    __('settlementpayout::app.errors.settlement-not-found')
                );
            }

            // Idempotent: an existing payout for this settlement is the answer,
            // and it is checked *first*. Approving moves the settlement out of
            // CLOSED, so a repeat call — a double-clicked button, a retried
            // request — used to hit the transition guard below and throw
            // "a settlement in status 4 cannot be approved", even though the
            // branch written to make this idempotent sat a few lines further
            // down and could never be reached for the case it was for.
            $existing = $this->payouts->findForSettlement($statement->tenant_id, $statement->id);
            if ($existing !== null) {
                return $existing;
            }

            if ($statement->status !== SettlementStatus::CLOSED) {
                throw InvalidSettlementTransitionException::forApproval($statement->status);
            }

            $account = $this->approvalAccount($statement, $data->vendorPayoutAccountId);

            $statement->status = SettlementStatus::APPROVED;
            $statement->approved_at = now();
            $statement->approved_by_id = $data->actorId;
            $statement->approved_by_type = $data->actorType;
            $statement->approval_note = $this->sanitizeText($data->note);
            $statement->save();

            $payout = new Payout([
                'tenant_id' => $statement->tenant_id,
                'vendor_id' => $statement->vendor_id,
                'settlement_id' => $statement->id,
                'payout_number' => $this->nextPayoutNumber($statement->tenant_id),
                'vendor_payout_account_id' => (int) $account->id,
                'currency_id' => $statement->currency_id,
                'destination_snapshot' => $this->maskDestination($account),
                'idempotency_key' => $data->idempotencyKey,
                'available_at' => $this->resolvePayoutAvailability($statement),
                'amount' => SettlementMath::normalizeScale($statement->net_amount),
                'provider' => (string) $account->provider,
                'status' => PayoutStatus::PENDING,
            ]);
            $payout->save();

            $statement->status = SettlementStatus::PAYOUT_PENDING;
            $statement->save();

            $this->recordEvent($payout, PayoutEventType::CREATED, $data->idempotencyKey, [
                'amount' => (string) $payout->amount,
                'vendor_payout_account_id' => $payout->vendor_payout_account_id,
            ]);

            return $payout;
        });
    }

    public function dispute(int $tenantId, int $settlementId, string $reason, ?int $actorId, ?string $actorType): Settlement
    {
        return DB::transaction(function () use ($tenantId, $settlementId, $reason, $actorId, $actorType): Settlement {
            $statement = $this->settlements->lockScoped($tenantId, $settlementId);
            if ($statement === null) {
                abort(404, __('settlementpayout::app.errors.settlement-not-found'));
            }
            if ($statement->status !== SettlementStatus::CLOSED) {
                throw InvalidSettlementTransitionException::forDispute($statement->status);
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

    public function resolveDispute(int $tenantId, int $settlementId, ?int $actorId, ?string $actorType): Settlement
    {
        return DB::transaction(function () use ($tenantId, $settlementId): Settlement {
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

    // --- Manual payout lifecycle ---------------------------------------

    public function markProcessing(int $tenantId, int $payoutId, string $idempotencyKey, ?int $actorId, ?string $actorType): Payout
    {
        return DB::transaction(function () use ($tenantId, $payoutId, $idempotencyKey, $actorId, $actorType): Payout {
            $this->settlements->lockTenant($tenantId);
            $payout = $this->transition($tenantId, $payoutId, PayoutStatus::PROCESSING, 'processed');
            $this->assertPayoutAccountStillVerified($payout);
            $statement = $this->assertPayoutStatementIntegrity($payout);
            $this->assertCurrentAttempt($payout, $statement);
            $this->assertPayoutAvailability($payout, $statement, CarbonImmutable::now('UTC'));
            $payout->processing_at = now();
            $payout->save();

            $this->recordEvent($payout, PayoutEventType::PROCESSING, $idempotencyKey, [
                'actor_id' => $actorId,
                'actor_type' => $actorType,
            ]);

            return $payout->fresh();
        });
    }

    public function recordPaid(ManualPayoutData $data): Payout
    {
        return DB::transaction(function () use ($data): Payout {
            $this->settlements->lockTenant($data->tenantId);
            // Idempotency: a duplicate completion key returns the prior paid payout.
            $prior = $this->events->findByIdempotencyKey($data->idempotencyKey);
            if ($prior !== null && $prior->payout_id !== null) {
                $payout = $this->payouts->findScoped($data->tenantId, $data->payoutId);
                if ($payout && $payout->status === PayoutStatus::PAID) {
                    return $payout;
                }
            }

            // Reference uniqueness in tenant/provider scope.
            $payout = $this->payouts->lockScoped($data->tenantId, $data->payoutId);
            if ($payout === null) {
                abort(404, __('settlementpayout::app.errors.payout-not-found'));
            }
            if ($payout->status !== PayoutStatus::PROCESSING) {
                throw InvalidPayoutTransitionException::make($payout->status, 'marked paid');
            }
            if ($this->payouts->referenceExists($payout->tenant_id, $data->provider, $data->transferReference, $payout->id)) {
                throw DuplicatePayoutReferenceException::forReference($data->transferReference);
            }

            $statement = $this->assertPayoutStatementIntegrity($payout);
            $this->assertCurrentAttempt($payout, $statement);
            $transferredAt = CarbonImmutable::parse($data->transferredAt, 'UTC')->utc();
            if ($transferredAt->isFuture()) {
                throw new PayoutNotAvailableException(__('settlementpayout::app.errors.transfer-in-future'));
            }
            $this->assertPayoutAvailability($payout, $statement, $transferredAt);

            $payout->provider = $data->provider;
            $payout->transfer_reference = $data->transferReference;
            $payout->transferred_at = $transferredAt;
            $payout->proof_reference = $this->sanitizeText($data->proofReference);
            $payout->note = $this->sanitizeText($data->note);
            $payout->status = PayoutStatus::PAID;
            $payout->paid_at = now();
            $payout->save();

            // Atomic settlement paid transition.
            $statement->status = SettlementStatus::PAID;
            $statement->paid_at = now();
            $statement->save();

            $this->recordEvent($payout, PayoutEventType::PAID, $data->idempotencyKey, [
                'transfer_reference' => $data->transferReference,
                'provider' => $data->provider,
            ]);

            return $payout->fresh();
        });
    }

    public function fail(int $tenantId, int $payoutId, string $idempotencyKey, ?string $code, ?string $reason, ?int $actorId, ?string $actorType): Payout
    {
        return DB::transaction(function () use ($tenantId, $payoutId, $idempotencyKey, $code, $reason): Payout {
            $payout = $this->transition($tenantId, $payoutId, PayoutStatus::FAILED, 'failed');
            $payout->failure_code = $this->sanitizeText($code);
            $payout->failure_reason = $this->sanitizeText($reason);
            $payout->failed_at = now();
            $payout->save();

            $this->recordEvent($payout, PayoutEventType::FAILED, $idempotencyKey, [
                'code' => $code,
            ]);

            return $payout->fresh();
        });
    }

    public function retry(int $tenantId, int $payoutId, string $idempotencyKey, ?int $actorId, ?string $actorType): Payout
    {
        return DB::transaction(function () use ($tenantId, $payoutId, $idempotencyKey): Payout {
            $payout = $this->payouts->lockScoped($tenantId, $payoutId);
            if ($payout === null) {
                abort(404, __('settlementpayout::app.errors.payout-not-found'));
            }
            if ($payout->status !== PayoutStatus::FAILED) {
                throw InvalidPayoutTransitionException::make($payout->status, 'retried');
            }
            $payout->status = PayoutStatus::PENDING;
            $payout->failure_code = null;
            $payout->failure_reason = null;
            $payout->save();

            $this->recordEvent($payout, PayoutEventType::RETRIED, $idempotencyKey, []);

            return $payout->fresh();
        });
    }

    public function hold(int $tenantId, int $payoutId, string $reason, string $idempotencyKey, ?int $actorId, ?string $actorType): Payout
    {
        return DB::transaction(function () use ($tenantId, $payoutId, $reason, $idempotencyKey, $actorId, $actorType): Payout {
            $payout = $this->payouts->lockScoped($tenantId, $payoutId);
            if ($payout === null) {
                abort(404, __('settlementpayout::app.errors.payout-not-found'));
            }
            if (! in_array($payout->status, [PayoutStatus::PENDING, PayoutStatus::PROCESSING], true)) {
                throw InvalidPayoutTransitionException::make($payout->status, 'held');
            }
            $payout->status = PayoutStatus::HELD;
            $payout->hold_reason = $this->sanitizeText($reason);
            $payout->held_at = now();
            $payout->held_by_id = $actorId;
            $payout->held_by_type = $actorType;
            $payout->save();

            $this->recordEvent($payout, PayoutEventType::HELD, $idempotencyKey, [
                'reason' => $reason,
                'actor_id' => $actorId,
            ]);

            return $payout->fresh();
        });
    }

    public function release(int $tenantId, int $payoutId, string $idempotencyKey, ?int $actorId, ?string $actorType): Payout
    {
        return DB::transaction(function () use ($tenantId, $payoutId, $idempotencyKey): Payout {
            $payout = $this->payouts->lockScoped($tenantId, $payoutId);
            if ($payout === null) {
                abort(404, __('settlementpayout::app.errors.payout-not-found'));
            }
            if ($payout->status !== PayoutStatus::HELD) {
                throw InvalidPayoutTransitionException::make($payout->status, 'released');
            }
            $payout->status = PayoutStatus::PENDING;
            $payout->save();

            $this->recordEvent($payout, PayoutEventType::RELEASED, $idempotencyKey, []);

            return $payout->fresh();
        });
    }

    public function cancel(int $tenantId, int $payoutId, string $idempotencyKey, ?string $reason, ?int $actorId, ?string $actorType): Payout
    {
        return DB::transaction(function () use ($tenantId, $payoutId, $idempotencyKey, $reason): Payout {
            $this->settlements->lockTenant($tenantId);
            $payout = $this->payouts->lockScoped($tenantId, $payoutId);
            if ($payout === null) {
                abort(404, __('settlementpayout::app.errors.payout-not-found'));
            }
            if (in_array($payout->status, [PayoutStatus::PAID, PayoutStatus::CANCELLED], true)) {
                throw InvalidPayoutTransitionException::make($payout->status, 'cancelled');
            }
            $payout->status = PayoutStatus::CANCELLED;
            $payout->cancelled_at = now();
            $payout->note = $this->sanitizeText($reason);
            $payout->save();

            $this->recordEvent($payout, PayoutEventType::CANCELLED, $idempotencyKey, [
                'reason' => $reason,
            ]);

            return $payout->fresh();
        });
    }

    public function recover(PayoutRecoveryData $data): Payout
    {
        return DB::transaction(function () use ($data): Payout {
            $this->settlements->lockTenant($data->tenantId);
            $cancelled = $this->payouts->lockScoped($data->tenantId, $data->payoutId);
            abort_if($cancelled === null, 404, __('settlementpayout::app.errors.payout-not-found'));

            $eventKey = 'payout-recovery:'.$cancelled->id;
            $reason = $this->sanitizeText($data->reason);
            if (! $data->transferConfirmedAbsent || $reason === '' || $data->idempotencyKey === '') {
                throw new PayoutRecoveryConflictException(__('settlementpayout::app.errors.recovery-evidence-required'));
            }

            $event = $this->events->findByIdempotencyKey($eventKey);
            $byKey = $this->payouts->findByIdempotencyKey($data->tenantId, $data->idempotencyKey);
            if ($byKey !== null) {
                if ($byKey->replaces_payout_id !== (int) $cancelled->id
                    || (int) $byKey->vendor_payout_account_id !== $data->vendorPayoutAccountId
                    || (int) $event?->payout_id !== (int) $byKey->id || ($event->payload['reason'] ?? null) !== $reason) {
                    throw new PayoutRecoveryConflictException(__('settlementpayout::app.errors.recovery-already-recorded'));
                }

                return $byKey;
            }

            if ($cancelled->status !== PayoutStatus::CANCELLED || $cancelled->paid_at !== null
                || $cancelled->transfer_reference !== null || $cancelled->provider_reference !== null
                || $cancelled->transferred_at !== null || $cancelled->proof_reference !== null) {
                throw new PayoutRecoveryConflictException(__('settlementpayout::app.errors.recovery-evidence-required'));
            }
            if ($event !== null || $this->payouts->findReplacement($data->tenantId, (int) $cancelled->id) !== null) {
                throw new PayoutRecoveryConflictException(__('settlementpayout::app.errors.recovery-already-recorded'));
            }

            $statement = $this->assertPayoutStatementIntegrity($cancelled);
            $this->assertCurrentAttempt($cancelled, $statement);
            $account = $this->approvalAccount($statement, $data->vendorPayoutAccountId);

            $replacement = Payout::create([
                'tenant_id' => $cancelled->tenant_id,
                'vendor_id' => $cancelled->vendor_id,
                'settlement_id' => $cancelled->settlement_id,
                'payout_number' => $this->nextPayoutNumber($data->tenantId),
                'vendor_payout_account_id' => (int) $account->id,
                'currency_id' => $cancelled->currency_id,
                'destination_snapshot' => $this->maskDestination($account),
                'idempotency_key' => $data->idempotencyKey,
                'amount' => $cancelled->amount,
                'provider' => (string) $account->provider,
                'status' => PayoutStatus::PENDING,
                'available_at' => $cancelled->available_at ?? $this->resolvePayoutAvailability($statement),
                'attempt_number' => $cancelled->attempt_number + 1,
                'replaces_payout_id' => $cancelled->id,
            ]);
            $this->recordEvent($replacement, PayoutEventType::RECOVERED, $eventKey, [
                'replaces_payout_id' => $cancelled->id,
                'transfer_confirmed_absent' => true,
                'reason' => $reason,
                'actor_id' => $data->actorId,
                'actor_type' => $data->actorType,
            ]);

            return $replacement;
        }, 3);
    }

    public function holdForAdmin(int $payoutId, string $reason, string $idempotencyKey, ?int $actorId, ?string $actorType): Payout
    {
        $payout = $this->payouts->findAny($payoutId);

        if ($payout === null) {
            abort(404, __('settlementpayout::app.errors.payout-not-found'));
        }

        return $this->hold(
            (int) $payout->tenant_id,
            (int) $payout->id,
            $reason,
            $idempotencyKey,
            $actorId,
            $actorType,
        );
    }

    public function releaseForAdmin(int $payoutId, string $idempotencyKey, ?int $actorId, ?string $actorType): Payout
    {
        $payout = $this->payouts->findAny($payoutId);

        if ($payout === null) {
            abort(404, __('settlementpayout::app.errors.payout-not-found'));
        }

        return $this->release(
            (int) $payout->tenant_id,
            (int) $payout->id,
            $idempotencyKey,
            $actorId,
            $actorType,
        );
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

    private function transition(int $tenantId, int $payoutId, PayoutStatus $target, string $action): Payout
    {
        $payout = $this->payouts->lockScoped($tenantId, $payoutId);
        if ($payout === null) {
            abort(404, __('settlementpayout::app.errors.payout-not-found'));
        }
        if ($target === PayoutStatus::PROCESSING && $payout->status !== PayoutStatus::PENDING) {
            throw InvalidPayoutTransitionException::make($payout->status, $action);
        }
        if ($target === PayoutStatus::FAILED && $payout->status !== PayoutStatus::PROCESSING) {
            throw InvalidPayoutTransitionException::make($payout->status, $action);
        }

        $payout->status = $target;

        return $payout;
    }

    private function approvalAccount(Settlement $statement, int $payoutAccountId): mixed
    {
        if ($this->lines->carryConsumed((int) $statement->tenant_id, (int) $statement->id)) {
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

        $approved = DB::table('tenant_vendors')
            ->where('tenant_id', $statement->tenant_id)
            ->where('vendor_id', $statement->vendor_id)
            ->where('status', 2)
            ->exists();
        if (! $approved) {
            throw IneligibleApprovalException::reason(
                __('settlementpayout::app.errors.unapproved-relationship')
            );
        }

        $this->assertStatementIntegrity($statement);

        // Verified same-scope payout account.
        try {
            $account = $this->payoutAccounts->findOneByTenantId($statement->tenant_id, $payoutAccountId);
        } catch (\Throwable) {
            throw IneligibleApprovalException::reason(
                __('settlementpayout::app.errors.account-not-found')
            );
        }
        if ($account === null || (int) $account->vendor_id !== $statement->vendor_id || ! $account->is_verified) {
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
            $account = $this->payoutAccounts->findOneByTenantId(
                (int) $payout->tenant_id,
                (int) $payout->vendor_payout_account_id,
            );
        } catch (\Throwable) {
            throw IneligibleApprovalException::reason(
                __('settlementpayout::app.errors.account-not-found')
            );
        }

        if ((int) $account->vendor_id !== (int) $payout->vendor_id || ! $account->is_verified) {
            throw IneligibleApprovalException::reason(
                __('settlementpayout::app.errors.account-not-verified')
            );
        }
    }

    private function recordEvent(Payout $payout, PayoutEventType $type, string $idempotencyKey, array $metadata): void
    {
        // Idempotent — a duplicate key marks the event ignored (no transition repeat).
        $existing = $this->events->findByIdempotencyKey($idempotencyKey);
        if ($existing !== null) {
            return;
        }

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
