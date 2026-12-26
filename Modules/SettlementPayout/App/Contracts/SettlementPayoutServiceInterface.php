<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Commission\App\Models\CommissionAdjustment;
use Modules\SettlementPayout\App\DTOs\ManualPayoutData;
use Modules\SettlementPayout\App\DTOs\PayoutEvidenceData;
use Modules\SettlementPayout\App\DTOs\PayoutRecoveryData;
use Modules\SettlementPayout\App\DTOs\SettlementApprovalData;
use Modules\SettlementPayout\App\Exceptions\DuplicatePayoutReferenceException;
use Modules\SettlementPayout\App\Exceptions\IneligibleApprovalException;
use Modules\SettlementPayout\App\Exceptions\InvalidPayoutTransitionException;
use Modules\SettlementPayout\App\Exceptions\InvalidSettlementTransitionException;
use Modules\SettlementPayout\App\Models\Payout;
use Modules\SettlementPayout\App\Models\Settlement;

/**
 * Façade for settlement review/approval and the manual payout lifecycle.
 * All scope (tenant/vendor) is resolved from context inside the service;
 * controllers never pass body tenant ids.
 */
interface SettlementPayoutServiceInterface
{
    // --- Reads (scoped) -------------------------------------------------

    public function listSettlements(int $tenantId, array $filters = [], int $perPage = 15, array $with = []);

    public function findSettlement(int $tenantId, int $settlementId, array $with = []): ?Settlement;

    public function listPayouts(int $tenantId, array $filters = [], int $perPage = 15, array $with = []);

    public function findPayout(int $tenantId, int $payoutId, array $with = []): ?Payout;

    public function eligibleSandboxPayout(int $tenantId, int $payoutId): Payout;

    public function requireHistoryPayout(?int $tenantId, int $payoutId): Payout;

    public function listPayoutHistory(?int $tenantId, int $payoutId, int $perPage): LengthAwarePaginator;

    public function canApprove(Settlement $statement): bool;

    public function canProcess(Payout $payout, ?int $actorId): bool;

    // --- Review & approval ---------------------------------------------

    /**
     * Approve a closed statement and atomically create one payout bound to a
     * verified same-scope payout account. Idempotent.
     *
     * @throws IneligibleApprovalException
     * @throws InvalidSettlementTransitionException
     */
    public function approve(SettlementApprovalData $data): Payout;

    public function dispute(int $tenantId, int $settlementId, string $reason, ?int $actorId, ?string $actorType): Settlement;

    public function rollForward(int $tenantId, int $settlementId, string $reason, int $actorId): Settlement;

    public function resolveDispute(int $tenantId, int $settlementId, ?int $actorId, ?string $actorType): Settlement;

    /**
     * Record a future manual adjustment via Commission's public contract;
     * never mutates a closed statement.
     */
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
    ): CommissionAdjustment;

    // --- Manual payout lifecycle ---------------------------------------

    public function markProcessing(int $tenantId, int $payoutId, string $idempotencyKey, ?int $actorId, ?string $actorType, string $bankAccountReference): Payout;

    /**
     * Record a successful manual transfer. Atomic payout + settlement paid
     * transition. Consumes actively reviewed evidence for the current transfer cycle.
     *
     * @throws DuplicatePayoutReferenceException
     * @throws InvalidPayoutTransitionException
     */
    public function recordPaid(ManualPayoutData $data): Payout;

    public function markOutcomeUnknown(int $tenantId, int $payoutId, string $idempotencyKey, string $reason, ?int $actorId, ?string $actorType): Payout;

    public function verifyEvidence(PayoutEvidenceData $data): Payout;

    public function fail(int $tenantId, int $payoutId, string $idempotencyKey, ?string $code, ?string $reason, ?int $actorId, ?string $actorType): Payout;

    public function retry(int $tenantId, int $payoutId, string $idempotencyKey, ?int $actorId, ?string $actorType): Payout;

    public function hold(int $tenantId, int $payoutId, string $reason, string $idempotencyKey, ?int $actorId, ?string $actorType): Payout;

    public function release(int $tenantId, int $payoutId, string $idempotencyKey, ?int $actorId, ?string $actorType): Payout;

    public function cancel(int $tenantId, int $payoutId, string $idempotencyKey, ?string $reason, ?int $actorId, ?string $actorType): Payout;

    public function recover(PayoutRecoveryData $data): Payout;

    public function holdForAdmin(int $payoutId, string $reason, string $idempotencyKey, ?int $actorId, ?string $actorType): Payout;

    public function releaseForAdmin(int $payoutId, string $idempotencyKey, ?int $actorId, ?string $actorType): Payout;

    // --- Admin ops -----------------------------------------------------

    public function findSettlementForAdmin(int $settlementId): Settlement;

    public function listSettlementLinesForAdmin(int $settlementId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function listSettlementLines(int $tenantId, int $settlementId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function listAllSettlements(array $filters = [], int $perPage = 15, array $with = []);

    public function listAllPayouts(array $filters = [], int $perPage = 15, array $with = []);

    // --- Vendor (read-only, dual-scoped) -------------------------------

    public function listSettlementsForVendor(int $tenantId, int $vendorId, array $filters = [], int $perPage = 15, array $with = []);

    public function findSettlementForVendor(int $tenantId, int $vendorId, int $settlementId, array $with = []): ?Settlement;

    public function listSettlementLinesForVendor(int $tenantId, int $vendorId, int $settlementId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function listPayoutsForVendor(int $tenantId, int $vendorId, array $filters = [], int $perPage = 15, array $with = []);

    public function findPayoutForVendor(int $tenantId, int $vendorId, int $payoutId, array $with = []): ?Payout;
}
