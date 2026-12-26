<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Services;

use App\Support\ApiPagination;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Loyalty\App\Contracts\LoyaltyAccountRepositoryInterface;
use Modules\Loyalty\App\Contracts\LoyaltyAdjustmentServiceInterface;
use Modules\Loyalty\App\Contracts\LoyaltyOperationsRepositoryInterface;
use Modules\Loyalty\App\Contracts\LoyaltyProgramRepositoryInterface;
use Modules\Loyalty\App\Enums\LoyaltyAdjustmentStatus;
use Modules\Loyalty\App\Enums\LoyaltyTransactionType;
use Modules\Loyalty\App\Exceptions\LoyaltyIneligibleException;
use Modules\Loyalty\App\Exceptions\LoyaltyStateConflictException;
use Modules\Loyalty\App\Queries\LoyaltyRelations;

/**
 * Maker-checker adjustment flow: below-threshold posts immediately; above-
 * threshold requires a different checker with step-up verification. Posts once.
 */
final class LoyaltyAdjustmentService implements LoyaltyAdjustmentServiceInterface
{
    public function __construct(
        private readonly LoyaltyProgramRepositoryInterface $programs,

        private LoyaltyOperationsRepositoryInterface $operations,
        private LoyaltyAccountRepositoryInterface $accounts,
        private LoyaltyEligibilityService $eligibility,
        private LoyaltyLedgerService $ledgerService,
        private LoyaltyLotAllocationService $lots,
        private LoyaltyRiskDetectionService $risk,
        private LoyaltyAuditService $audit,
    ) {}

    public function list(int $tenantId, array $filters = [], int $perPage = 15): array
    {
        $p = $this->operations->adjustmentQueryForTenant($tenantId)
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', (int) $s))
            ->with(['loyaltyAccount' => LoyaltyRelations::tenant($tenantId),
                'loyaltyAccount.user' => LoyaltyRelations::customer($tenantId), 'maker', 'checker'])
            ->latest()->paginate(ApiPagination::limit($perPage));

        return [
            'items' => $p->items(),
            'pagination' => ApiPagination::metadata($p),
        ];
    }

    public function submit(int $tenantId, int $actorId, string $accountPublicId, array $data): array
    {
        return DB::transaction(function () use ($tenantId, $actorId, $accountPublicId, $data): array {
            $account = $this->accounts->findByPublicId($tenantId, $accountPublicId, lock: true)
                ?? throw LoyaltyIneligibleException::for('account_not_found');

            $version = $this->eligibility->resolveActiveVersion($tenantId, $account->loyalty_program_id);
            $threshold = (int) $version->adjustment_threshold_points;
            $signed = (int) $data['points']; // may be negative
            $requiresApproval = $version->maker_checker_required || ($threshold > 0 && abs($signed) > $threshold);
            $idempotencyKey = (string) ($data['idempotency_key'] ?? 'adjust:'.Str::uuid());

            // BR-LY-015.2: replaying a submission must return the original
            // request rather than posting a second adjustment. Without this the
            // (tenant_id, idempotency_key) unique index surfaced as a 500.
            $replay = $this->operations->adjustmentQueryForTenant($tenantId)
                ->where('idempotency_key', $idempotencyKey)
                ->first();
            if ($replay !== null) {
                if ((int) $replay->loyalty_account_id !== (int) $account->id || (int) $replay->points !== $signed) {
                    throw new LoyaltyStateConflictException(trans('loyalty::app.duplicate_idempotency'));
                }

                return ['public_id' => $replay->public_id, 'status' => $replay->status->key()];
            }

            $request = $this->operations->createAdjustmentRequest([
                'tenant_id' => $tenantId,
                'public_id' => (string) Str::uuid(),
                'loyalty_account_id' => $account->id,
                'program_version_id' => $version->id,
                'points' => $signed,
                'reason_code' => $data['reason_code'] ?? 1,
                'explanation' => $data['explanation'] ?? null,
                'credit_expiry_policy' => $data['credit_expiry_policy'] ?? 1,
                'credit_expires_at' => $data['credit_expires_at'] ?? null,
                'status' => $requiresApproval
                    ? LoyaltyAdjustmentStatus::PENDING->value
                    : LoyaltyAdjustmentStatus::APPROVED->value,
                'maker_type' => 'tenant_admin',
                'maker_id' => $actorId,
                'idempotency_key' => $idempotencyKey,
            ]);

            if (! $requiresApproval) {
                $this->postAdjustment($tenantId, $account->id, $version->id, $signed, $request, $actorId);
            }
            $this->audit->record(
                $tenantId,
                'loyalty.adjustment.submitted',
                'loyalty_adjustment',
                $request->public_id,
                'tenant-api',
                'tenant_admin',
                $actorId,
                reason: $request->explanation,
                after: ['points' => $signed, 'status' => $request->status->value],
            );

            return ['public_id' => $request->public_id, 'status' => $request->status->key()];
        }, 3);
    }

    public function approve(int $tenantId, int $actorId, string $adjustmentPublicId, string $decisionNote, bool $stepUpVerified = false): array
    {
        return DB::transaction(function () use ($tenantId, $actorId, $adjustmentPublicId, $decisionNote, $stepUpVerified): array {
            $request = $this->operations->findAdjustmentByPublicId($tenantId, $adjustmentPublicId, lock: true);
            if ($request === null) {
                throw LoyaltyIneligibleException::for('account_not_found');
            }
            if ($request->status !== LoyaltyAdjustmentStatus::PENDING) {
                throw LoyaltyStateConflictException::for('adjustment_not_pending');
            }
            if ($request->maker_id === $actorId && $request->maker_type === 'tenant_admin') {
                throw new LoyaltyStateConflictException(trans('loyalty::app.adjustment_self_approval'));
            }
            $this->postAdjustment(
                $tenantId,
                (int) $request->loyalty_account_id,
                (int) $request->program_version_id,
                (int) $request->points,
                $request,
                $actorId,
                $decisionNote
            );
            if ($stepUpVerified) {
                $this->operations->updateAdjustmentRequest($request, ['step_up_verified_at' => now()]);
            }
            $this->audit->record(
                $tenantId,
                'loyalty.adjustment.approved',
                'loyalty_adjustment',
                $request->public_id,
                'tenant-api',
                'tenant_admin',
                $actorId,
                reason: $decisionNote,
                after: ['status' => LoyaltyAdjustmentStatus::POSTED->value],
            );

            return ['public_id' => $request->public_id, 'status' => LoyaltyAdjustmentStatus::POSTED->key()];
        }, 3);
    }

    public function reject(int $tenantId, int $actorId, string $adjustmentPublicId, string $decisionNote, bool $stepUpVerified = false): array
    {
        return DB::transaction(function () use ($tenantId, $actorId, $adjustmentPublicId, $decisionNote, $stepUpVerified): array {
            $request = $this->operations->findAdjustmentByPublicId($tenantId, $adjustmentPublicId, lock: true);
            if ($request === null) {
                throw LoyaltyIneligibleException::for('account_not_found');
            }
            if ($request->status !== LoyaltyAdjustmentStatus::PENDING) {
                throw LoyaltyStateConflictException::for('adjustment_not_pending');
            }
            $this->operations->updateAdjustmentRequest($request, [
                'status' => LoyaltyAdjustmentStatus::REJECTED->value,
                'checker_type' => 'tenant_admin',
                'checker_id' => $actorId,
                'decision_note' => $decisionNote,
                'decided_at' => now(),
                'step_up_verified_at' => $stepUpVerified ? now() : null,
            ]);
            $this->audit->record(
                $tenantId,
                'loyalty.adjustment.rejected',
                'loyalty_adjustment',
                $request->public_id,
                'tenant-api',
                'tenant_admin',
                $actorId,
                reason: $decisionNote,
                after: ['status' => LoyaltyAdjustmentStatus::REJECTED->value],
            );

            return ['public_id' => $request->public_id, 'status' => LoyaltyAdjustmentStatus::REJECTED->key()];
        }, 3);
    }

    private function postAdjustment(int $tenantId, int $accountId, int $versionId, int $signed, $request, int $actorId, ?string $note = null): void
    {
        $account = $this->accounts->lockById($tenantId, $accountId);
        $version = $this->programs->versionQueryForTenant($tenantId)
            ->find($versionId);
        $floor = (int) ($version?->negative_floor ?? 0);
        if ($signed < 0) {
            $balance = (int) $account->points_balance;
            $reserved = (int) $account->reserved_points;
            $after = $balance + $signed;
            if ($after < ($reserved > 0 ? max($floor, $reserved) : $floor)) {
                throw new LoyaltyStateConflictException(trans('loyalty::app.adjustment_below_floor'));
            }
            $lotDebit = max(0, $balance) - max(0, $after);
            if ($this->lots->debitLots($tenantId, $accountId, $lotDebit) !== $lotDebit) {
                throw LoyaltyStateConflictException::for('insufficient_points');
            }
        }

        $tx = $this->ledgerService->post(
            tenantId: $tenantId,
            accountId: $accountId,
            type: $signed >= 0 ? LoyaltyTransactionType::MANUAL_CREDIT : LoyaltyTransactionType::MANUAL_DEBIT,
            signedPoints: $signed,
            idempotencyKey: 'adjust:post:'.$request->id,
            sourceEventKey: 'adjust:post:'.$request->id,
            programVersionId: $versionId,
            context: [
                'reference_type' => 'loyalty_adjustment_request',
                'reference_id' => $request->id,
                'actor_type' => 'tenant_admin',
                'actor_id' => $actorId,
                'expires_at' => $signed > 0 ? $this->creditExpiry($request, $version) : null,
            ],
        );
        $this->risk->manualAdjustment($tenantId, $accountId, (int) $request->id, $signed);
        $this->operations->updateAdjustmentRequest($request, [
            'status' => LoyaltyAdjustmentStatus::POSTED->value,
            'checker_type' => 'tenant_admin',
            'checker_id' => $actorId,
            'decision_note' => $note,
            'decided_at' => now(),
            'posted_transaction_id' => $tx->id,
        ]);
    }

    /**
     * BR-LY-015.2: a manual credit carries an expiry rule. Policy is
     * 1 = follow the program version's expiry window, 2 = the explicit date
     * captured on the request, 3 = never expires.
     */
    private function creditExpiry($request, $version): ?Carbon
    {
        return match ((int) $request->credit_expiry_policy) {
            2 => $request->credit_expires_at,
            3 => null,
            default => $version?->expiry_days !== null
                ? now()->addDays((int) $version->expiry_days)
                : null,
        };
    }
}
