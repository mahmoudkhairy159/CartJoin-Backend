<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Loyalty\App\Enums\LoyaltyLotStatus;
use Modules\Loyalty\App\Enums\LoyaltyTransactionType;
use Modules\Loyalty\App\Events\PointsEarned;
use Modules\Loyalty\App\Events\PointsRedeemed;
use Modules\Loyalty\App\Exceptions\IdempotencyConflictException;
use Modules\Loyalty\App\Models\LoyaltyAccount;
use Modules\Loyalty\App\Models\LoyaltyPointLot;
use Modules\Loyalty\App\Models\LoyaltyTransaction;
use Modules\Loyalty\App\Repositories\LoyaltyAccountRepository;
use Modules\Loyalty\App\Repositories\LoyaltyLedgerRepository;

/**
 * The sole transactional writer of posted balances, ledger entries, and lots.
 * Every financial mutation flows through here inside one DB transaction with a
 * deadlock-retry count. Account projections are locked + reconciled to the
 * ledger/lot invariant on every post.
 */
final class LoyaltyLedgerService
{
    public function __construct(
        private LoyaltyAccountRepository $accounts,
        private LoyaltyLedgerRepository $ledger,
    ) {}

    /**
     * Post a signed ledger entry + update account projections + (optionally)
     * create/reverse a lot. Idempotent by idempotencyKey and sourceEventKey.
     *
     * @param  array{actor_type?: ?string, actor_id?: ?int, reference_type?: ?string, reference_id?: ?int}  $context
     */
    public function post(
        int $tenantId,
        int $accountId,
        LoyaltyTransactionType $type,
        int $signedPoints,
        string $idempotencyKey,
        ?string $sourceEventKey = null,
        ?int $programVersionId = null,
        array $context = [],
        ?\Closure $afterPosted = null,
    ): LoyaltyTransaction {
        return DB::transaction(function () use ($tenantId, $accountId, $type, $signedPoints, $idempotencyKey, $sourceEventKey, $programVersionId, $context, $afterPosted): LoyaltyTransaction {
            // Idempotency: return prior entry on key reuse. Source-event key
            // also dedupes across replayed producer events.
            $existing = $this->ledger->findTransactionByIdempotencyKey($tenantId, $idempotencyKey)
                ?? ($sourceEventKey !== null ? $this->ledger->findTransactionBySourceEventKey($tenantId, $sourceEventKey) : null);
            if ($existing !== null) {
                $this->assertSameMutation($existing, $accountId, $type, $signedPoints);

                return $existing;
            }

            $account = $this->accounts->lockById($tenantId, $accountId);
            if ($account === null) {
                throw new \RuntimeException('Loyalty account not found.');
            }

            // The first check is a fast path. Re-check after the account lock
            // so concurrent delivery/refund workers cannot both pass the check
            // and race into the tenant-scoped unique constraint.
            $existing = $this->ledger->findTransactionByIdempotencyKey($tenantId, $idempotencyKey)
                ?? ($sourceEventKey !== null ? $this->ledger->findTransactionBySourceEventKey($tenantId, $sourceEventKey) : null);
            if ($existing !== null) {
                $this->assertSameMutation($existing, $accountId, $type, $signedPoints);

                return $existing;
            }

            $before = (int) $account->points_balance;
            $after = $before + $signedPoints;

            $transaction = LoyaltyTransaction::query()->create([
                'tenant_id' => $tenantId,
                'public_id' => (string) Str::uuid(),
                'loyalty_account_id' => $accountId,
                'program_version_id' => $programVersionId,
                'type' => $type,
                'points' => $signedPoints,
                'balance_before' => $before,
                'balance_after' => $after,
                'idempotency_key' => $idempotencyKey,
                'source_event_key' => $sourceEventKey,
                'reversal_of_transaction_id' => $context['reversal_of_transaction_id'] ?? null,
                'reference_type' => $context['reference_type'] ?? null,
                'reference_id' => $context['reference_id'] ?? null,
                'actor_type' => $context['actor_type'] ?? null,
                'actor_id' => $context['actor_id'] ?? null,
                'effective_at' => now(),
                'calculation_snapshot' => $context['calculation_snapshot'] ?? null,
                'metadata' => $context['metadata'] ?? null,
                'expires_at' => $context['expires_at'] ?? null,
            ]);

            // Update projections.
            $update = [
                'points_balance' => $after,
                'lock_version' => DB::raw('lock_version + 1'),
                'last_activity_at' => now(),
            ];
            if (in_array($type, [
                LoyaltyTransactionType::PURCHASE_EARN,
                LoyaltyTransactionType::FIRST_ORDER_BONUS,
                LoyaltyTransactionType::REFERRAL_BONUS,
                LoyaltyTransactionType::BIRTHDAY_BONUS,
                LoyaltyTransactionType::REVIEW_BONUS,
                LoyaltyTransactionType::CAMPAIGN_BONUS,
            ], true)) {
                $update['lifetime_points_earned'] = DB::raw('lifetime_points_earned + '.max(0, $signedPoints));
            }
            $qualifyingPointsDelta = (int) ($context['qualifying_points_delta']
                ?? ($type === LoyaltyTransactionType::PURCHASE_EARN ? max(0, $signedPoints) : 0));
            if ($qualifyingPointsDelta !== 0) {
                $update['qualifying_points'] = DB::raw('GREATEST(qualifying_points + '.$qualifyingPointsDelta.', 0)');
            }
            $qualifyingSpendDelta = (int) ($context['qualifying_spend_minor_delta'] ?? 0);
            if ($qualifyingSpendDelta !== 0) {
                $update['qualifying_spend_minor'] = DB::raw('GREATEST(qualifying_spend_minor + '.$qualifyingSpendDelta.', 0)');
            }
            LoyaltyAccount::query()
                ->where('tenant_id', $tenantId)
                ->whereKey($accountId)
                ->update($update);

            // Create/refresh a lot for credits; reverse lot for debits handled
            // by the caller via LoyaltyLotAllocationService for FIFO precision.
            if ($type->isCredit() && $signedPoints > 0) {
                $lot = LoyaltyPointLot::query()->create([
                    'tenant_id' => $tenantId,
                    'public_id' => (string) Str::uuid(),
                    'loyalty_account_id' => $accountId,
                    'source_transaction_id' => $transaction->id,
                    'program_version_id' => $programVersionId,
                    'original_points' => $signedPoints,
                    'remaining_points' => min($signedPoints, max(0, $after)),
                    'reserved_points' => 0,
                    'earned_at' => now(),
                    'expires_at' => $context['expires_at'] ?? null,
                    'status' => $after > 0 ? LoyaltyLotStatus::AVAILABLE->value : LoyaltyLotStatus::CONSUMED->value,
                    'lock_version' => 0,
                ]);
                $transaction->setRelation('pointLot', $lot);
            }

            if ($afterPosted !== null) {
                $afterPosted($transaction, $account);
            }

            $event = match ($type) {
                LoyaltyTransactionType::PURCHASE_EARN,
                LoyaltyTransactionType::FIRST_ORDER_BONUS,
                LoyaltyTransactionType::REFERRAL_BONUS,
                LoyaltyTransactionType::BIRTHDAY_BONUS,
                LoyaltyTransactionType::REVIEW_BONUS,
                LoyaltyTransactionType::CAMPAIGN_BONUS => new PointsEarned(
                    $tenantId,
                    $account->public_id,
                    $sourceEventKey,
                    now(),
                    ['transaction_public_id' => $transaction->public_id, 'points' => $signedPoints],
                ),
                LoyaltyTransactionType::REDEMPTION_DEBIT,
                LoyaltyTransactionType::REDEMPTION_RESTORE => new PointsRedeemed(
                    $tenantId,
                    $account->public_id,
                    $sourceEventKey,
                    now(),
                    ['transaction_public_id' => $transaction->public_id, 'points' => $signedPoints],
                ),
                default => null,
            };
            if ($event !== null && $signedPoints !== 0) {
                DB::afterCommit(fn () => event($event));
            }

            return $transaction;
        }, 3);
    }

    private function assertSameMutation(
        LoyaltyTransaction $existing,
        int $accountId,
        LoyaltyTransactionType $type,
        int $signedPoints,
    ): void {
        if (
            (int) $existing->loyalty_account_id !== $accountId
            || $existing->type !== $type
            || (int) $existing->points !== $signedPoints
        ) {
            throw new IdempotencyConflictException('The idempotency key was already used for a different loyalty mutation.');
        }
    }
}
