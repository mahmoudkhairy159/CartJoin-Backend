<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Modules\Commission\App\Contracts\CommissionServiceInterface;
use Modules\Commission\App\DTOs\CommissionAdjustmentData;
use Modules\Commission\App\Enums\CommissionAdjustmentType;
use Modules\SettlementPayout\App\Contracts\SettlementLineRepositoryInterface;
use Modules\SettlementPayout\App\Contracts\SettlementPayoutServiceInterface;
use Modules\SettlementPayout\App\Contracts\SettlementRepositoryInterface;
use Modules\SettlementPayout\App\DTOs\ManualPayoutData;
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

            $this->assertApprovalEligible($statement, $data);

            $account = $this->payoutAccounts->findOneByTenantId(
                $statement->tenant_id,
                $data->vendorPayoutAccountId,
            );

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
        int $vendorId,
        int $currencyId,
        string $amount,
        string $reason,
        ?int $actorId,
        ?string $actorType,
    ): mixed {
        // Append-only: record a Commission adjustment for future inclusion.
        // Never mutates a closed statement (REQ-058-007).
        return $this->commission->recordAdjustment(new CommissionAdjustmentData(
            tenantId: $tenantId,
            vendorId: $vendorId,
            currencyId: $currencyId,
            amount: SettlementMath::normalizeScale($amount),
            type: CommissionAdjustmentType::MANUAL,
            reason: $this->sanitizeText($reason),
            actorId: $actorId,
            actorType: $actorType,
        ));
    }

    // --- Manual payout lifecycle ---------------------------------------

    public function markProcessing(int $tenantId, int $payoutId, string $idempotencyKey, ?int $actorId, ?string $actorType): Payout
    {
        return DB::transaction(function () use ($tenantId, $payoutId, $idempotencyKey, $actorId, $actorType): Payout {
            $payout = $this->transition($tenantId, $payoutId, PayoutStatus::PROCESSING, 'processed');
            $this->assertPayoutAccountStillVerified($payout);
            $this->assertPayoutStatementIntegrity($payout);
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

            $this->assertPayoutStatementIntegrity($payout);

            $payout->provider = $data->provider;
            $payout->transfer_reference = $data->transferReference;
            $payout->transferred_at = $data->transferredAt;
            $payout->proof_reference = $this->sanitizeText($data->proofReference);
            $payout->note = $this->sanitizeText($data->note);
            $payout->status = PayoutStatus::PAID;
            $payout->paid_at = now();
            $payout->save();

            // Atomic settlement paid transition.
            $statement = $this->settlements->findScoped($payout->tenant_id, (int) $payout->settlement_id);
            if ($statement !== null) {
                $statement->status = SettlementStatus::PAID;
                $statement->paid_at = now();
                $statement->save();
            }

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
        $statement = $this->settlements->findForAdmin($settlementId);
        if ($statement === null) {
            abort(404, __('settlementpayout::app.errors.settlement-not-found'));
        }

        return $this->lines->listForSettlement((int) $statement->tenant_id, $settlementId, $filters, $perPage);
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

    private function assertApprovalEligible(Settlement $statement, SettlementApprovalData $data): void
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

        if ((int) $setting->currency_id !== (int) $statement->currency_id) {
            throw IneligibleApprovalException::reason(
                __('settlementpayout::app.errors.currency-mismatch')
            );
        }

        $minimum = SettlementMath::normalizeScale((string) ($setting->minimum_payout_amount ?? '0.00'));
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
            $account = $this->payoutAccounts->findOneByTenantId($statement->tenant_id, $data->vendorPayoutAccountId);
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

    }

    private function assertPayoutStatementIntegrity(Payout $payout): void
    {
        $statement = $this->settlements->findScoped((int) $payout->tenant_id, (int) $payout->settlement_id);
        if ($statement === null || (int) $statement->vendor_id !== (int) $payout->vendor_id
            || (int) $statement->currency_id !== (int) $payout->currency_id
            || SettlementMath::cmp((string) $statement->net_amount, (string) $payout->amount) !== 0
            || $this->lines->carryConsumed((int) $payout->tenant_id, (int) $statement->id)) {
            throw IneligibleApprovalException::reason(__('settlementpayout::app.errors.financial-review-required'));
        }
        $this->assertStatementIntegrity($statement);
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
