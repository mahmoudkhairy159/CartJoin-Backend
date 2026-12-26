<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Services;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Loyalty\App\Contracts\LoyaltyCheckoutInterface;
use Modules\Loyalty\App\DTOs\OrderLoyaltyRedemptionResult;
use Modules\Loyalty\App\DTOs\RedemptionPreviewResult;
use Modules\Loyalty\App\DTOs\RedemptionReservationResult;
use Modules\Loyalty\App\DTOs\ReservationAllocationSummary;
use Modules\Loyalty\App\Enums\LoyaltyAccountStatus;
use Modules\Loyalty\App\Enums\LoyaltyReservationStatus;
use Modules\Loyalty\App\Enums\LoyaltyTransactionType;
use Modules\Loyalty\App\Events\LoyaltyAllocationRecorded;
use Modules\Loyalty\App\Events\PointsReserved;
use Modules\Loyalty\App\Exceptions\IdempotencyConflictException;
use Modules\Loyalty\App\Exceptions\LoyaltyIneligibleException;
use Modules\Loyalty\App\Exceptions\LoyaltyStateConflictException;
use Modules\Loyalty\App\Models\LoyaltyAccount;
use Modules\Loyalty\App\Models\LoyaltyRedemptionReservation;
use Modules\Loyalty\App\Models\LoyaltyReservationAllocation;
use Modules\Loyalty\App\Models\OrderLoyaltyRedemption;
use Modules\Loyalty\App\Models\OrderLoyaltyRedemptionAllocation;
use Modules\Loyalty\App\Repositories\LoyaltyAccountRepository;
use Modules\Loyalty\App\Repositories\LoyaltyLedgerRepository;
use Modules\Loyalty\App\Repositories\LoyaltyReservationRepository;
use Modules\Loyalty\App\Support\Money;

/**
 * Atomic checkout redemption: side-effect-free preview, lot-backed reservation,
 * exact terminal consume/release/expire. Account is locked first, then FIFO
 * lots, within one DB transaction. One terminal transition per reservation.
 */
final class LoyaltyRedemptionService implements LoyaltyCheckoutInterface
{
    public function __construct(
        private LoyaltyAccountRepository $accounts,
        private LoyaltyLedgerRepository $ledger,
        private LoyaltyReservationRepository $reservations,
        private LoyaltyEligibilityService $eligibility,
        private LoyaltyLotAllocationService $lots,
        private LoyaltyLedgerService $ledgerService,
        private LoyaltyRedemptionAllocationService $allocationService,
        private LoyaltyOrderHoldGuardService $holdGuard,
    ) {}

    public function preview(int $tenantId, int $userId, int $cartId, int $currencyId, int $pointsRequested, string $cartTotal): RedemptionPreviewResult
    {
        return $this->eligibility->preview($tenantId, $userId, $currencyId, $pointsRequested, $cartTotal);
    }

    public function reserve(int $tenantId, int $userId, int $cartId, int $currencyId, int $pointsRequested, string $cartTotal, string $idempotencyKey, string $policyChecksum): RedemptionReservationResult
    {
        return DB::transaction(function () use ($tenantId, $userId, $cartId, $currencyId, $pointsRequested, $cartTotal, $idempotencyKey, $policyChecksum): RedemptionReservationResult {
            // Idempotent replay of the same key returns the prior reservation.
            $existing = $this->reservations->findByIdempotencyKey($tenantId, $idempotencyKey);
            if ($existing !== null) {
                $existing->loadMissing('loyaltyAccount');
                if ((int) $existing->loyaltyAccount?->user_id !== $userId) {
                    throw (new ModelNotFoundException)->setModel(LoyaltyRedemptionReservation::class);
                }
                if (
                    (int) $existing->cart_id !== $cartId
                    || (int) $existing->currency_id !== $currencyId
                    || (int) $existing->requested_points !== $pointsRequested
                    || $existing->policy_checksum !== $policyChecksum
                ) {
                    throw new IdempotencyConflictException(trans('loyalty::app.duplicate_idempotency'));
                }

                return $this->toResult($existing, $cartTotal, wasReplay: true);
            }

            $account = $this->eligibility->resolveAccount($tenantId, $userId, $currencyId);
            $account = $this->accounts->lockById($tenantId, $account->id);
            $version = $this->eligibility->resolveActiveVersion($tenantId, $account->loyalty_program_id);

            // Verify policy checksum to catch stale previews.
            if ($this->eligibility->checksum($version, $account) !== $policyChecksum) {
                throw new LoyaltyStateConflictException(trans('loyalty::app.stale_policy'));
            }

            // Release any prior active reservation for this cart (one logical application).
            $prior = $this->reservations->findActiveForCart($tenantId, $cartId, lock: true);
            if ($prior !== null) {
                $this->releaseReservation($tenantId, $prior);
            }

            // Re-validate against the locked balance.
            $preview = $this->eligibility->preview($tenantId, $userId, $currencyId, $pointsRequested, $cartTotal);
            $points = $preview->applicablePoints;
            if ($points <= 0) {
                throw new LoyaltyIneligibleException(trans('loyalty::app.insufficient_points'));
            }

            // Lock + reserve from FIFO lots.
            $lotAllocations = $this->lots->reserveFromLots($tenantId, $account->id, $points);

            $ttl = (int) ($version->reservation_ttl_minutes ?: config('loyalty.reservation_ttl_minutes', 30));
            $reservation = LoyaltyRedemptionReservation::query()->create([
                'tenant_id' => $tenantId,
                'public_id' => (string) Str::uuid(),
                'loyalty_account_id' => $account->id,
                'cart_id' => $cartId,
                'order_id' => null,
                'program_version_id' => $version->id,
                'currency_id' => $currencyId,
                'requested_points' => $pointsRequested,
                'reserved_points' => $points,
                'value_minor' => Money::toMinor($preview->applicableValue),
                'status' => LoyaltyReservationStatus::ACTIVE->value,
                'idempotency_key' => $idempotencyKey,
                'policy_checksum' => $policyChecksum,
                'expires_at' => now()->addMinutes($ttl),
            ]);

            foreach ($lotAllocations as $alloc) {
                LoyaltyReservationAllocation::query()->create([
                    'tenant_id' => $tenantId,
                    'reservation_id' => $reservation->id,
                    'point_lot_id' => $alloc['lot']->id,
                    'points' => $alloc['points'],
                ]);
            }

            // Bump account reserved_points projection.
            LoyaltyAccount::query()
                ->where('tenant_id', $tenantId)
                ->whereKey($account->id)
                ->update([
                    'reserved_points' => DB::raw('reserved_points + '.$points),
                    'lock_version' => DB::raw('lock_version + 1'),
                    'last_activity_at' => now(),
                ]);

            DB::afterCommit(fn () => event(new PointsReserved(
                $tenantId,
                $account->public_id,
                'reservation:'.$reservation->id,
                now(),
                ['reservation_public_id' => $reservation->public_id, 'points' => $points],
            )));

            return $this->toResult($reservation, $cartTotal);
        }, 3);
    }

    public function releaseCart(int $tenantId, int $cartId, string $idempotencyKey): void
    {
        DB::transaction(function () use ($tenantId, $cartId): void {
            $candidate = $this->reservations->findActiveForCart($tenantId, $cartId);
            if ($candidate !== null) {
                $this->accounts->lockById($tenantId, $candidate->loyalty_account_id);
                $reservation = $this->reservations->findByPublicId($tenantId, $candidate->public_id, lock: true);
                if ($reservation !== null && $reservation->order_id === null) {
                    $this->releaseReservation($tenantId, $reservation);
                }
            }
        }, 3);
    }

    public function activeAdjustmentForCart(int $tenantId, int $cartId, ?string $eligibleTotal = null): string
    {
        $reservation = $this->reservations->findActiveForCart($tenantId, $cartId);
        if ($reservation === null || $reservation->expires_at->lte(now())) {
            return '0.00';
        }

        $value = Money::fromMinor((int) $reservation->value_minor);
        if ($eligibleTotal !== null) {
            $account = $reservation->loyaltyAccount;
            if ($account === null) {
                throw LoyaltyStateConflictException::for('reservation_not_active');
            }
            $this->eligibility->resolveAccount($tenantId, (int) $account->user_id, (int) $reservation->currency_id);
            $version = $this->eligibility->resolveActiveVersion($tenantId, (int) $account->loyalty_program_id);
            $reason = null;
            if ((int) $version->id !== (int) $reservation->program_version_id
                || bccomp($value, $this->eligibility->applyCaps($version, $value, $eligibleTotal, $reason), 2) !== 0) {
                throw LoyaltyStateConflictException::for('stale_policy');
            }
        }

        return $value;
    }

    public function attachOrder(int $tenantId, int $cartId, int $orderId, ?string $expectedValue = null): void
    {
        DB::transaction(function () use ($tenantId, $cartId, $orderId, $expectedValue): void {
            if ($expectedValue !== null && bccomp($expectedValue, '0.00', 2) === 0) {
                return;
            }
            $reservation = $this->reservations->findActiveForCart($tenantId, $cartId, lock: true);
            if ($reservation === null || $reservation->expires_at->lte(now())) {
                if ($expectedValue !== null) {
                    throw LoyaltyStateConflictException::for('reservation_not_active');
                }

                return;
            }
            if ((int) $reservation->value_minor <= 0
                || ($expectedValue !== null && Money::toMinor($expectedValue) !== (int) $reservation->value_minor)) {
                throw LoyaltyStateConflictException::for('stale_policy');
            }

            if ($reservation->order_id !== null && (int) $reservation->order_id !== $orderId) {
                throw new LoyaltyStateConflictException(trans('loyalty::app.reservation_not_active'));
            }

            $reservation->update(['order_id' => $orderId]);
        }, 3);
    }

    /**
     * Multi-vendor checkout: divide the customer's single cart reservation
     * into one child reservation per order that absorbed loyalty value, and
     * move the parent to the terminal SPLIT status.
     *
     * Invariants preserved:
     *  - SUM(child.reserved_points) === parent.reserved_points and
     *    SUM(child.value_minor) === parent.value_minor (largest-remainder
     *    integer allocation, weighted by each order's loyalty value), so
     *    the account's `reserved_points` projection needs no change.
     *  - Child lot allocations are carved FIFO out of the parent's rows,
     *    per lot, so SUM(child allocations per lot) === parent allocation
     *    for that lot and every lot's `reserved_points` needs no change.
     *  - Each child is an ordinary ACTIVE reservation with `order_id` set;
     *    consume() / releaseOrder() / refund restoration keep working per
     *    order with no knowledge of the split.
     *
     * Lock order matches reserve(): account first, then the reservation.
     *
     * @param  list<array{order_id: int, value: string}>  $legs
     */
    public function attachOrders(int $tenantId, int $cartId, array $legs): void
    {
        $legs = $this->normalizeSplitLegs($legs);
        $legs = array_values(array_filter($legs, fn (array $leg) => Money::toMinor($leg['value']) > 0));
        if ($legs === []) {
            return;
        }

        DB::transaction(function () use ($tenantId, $cartId, $legs): void {
            $reservation = $this->reservations->findActiveForCart($tenantId, $cartId);
            if ($reservation === null) {
                foreach ($legs as $leg) {
                    $child = $this->reservations->queryForTenant($tenantId)->where('cart_id', $cartId)
                        ->where('order_id', $leg['order_id'])->latest('id')->first();
                    if ($child === null || (int) $child->value_minor !== Money::toMinor($leg['value'])) {
                        throw LoyaltyStateConflictException::for('reservation_not_active');
                    }
                }

                return;
            }

            $this->accounts->lockById($tenantId, (int) $reservation->loyalty_account_id);
            $reservation = $this->reservations->findByPublicId($tenantId, $reservation->public_id, lock: true)
                ?? throw new LoyaltyStateConflictException(trans('loyalty::app.reservation_not_active'));
            if ($reservation->status !== LoyaltyReservationStatus::ACTIVE || $reservation->expires_at->lte(now())) {
                throw LoyaltyStateConflictException::for('reservation_not_active');
            }

            $weights = array_map(static fn (array $leg): int => Money::toMinor($leg['value']), $legs);
            if (array_sum($weights) !== (int) $reservation->value_minor) {
                throw LoyaltyStateConflictException::for('reservation_not_active');
            }
            $pointShares = $this->largestRemainder((int) $reservation->reserved_points, $weights);
            $valueShares = $this->largestRemainder((int) $reservation->value_minor, $weights);
            foreach ($pointShares as $index => $points) {
                if ($points === 0 && $valueShares[$index] > 0) {
                    throw LoyaltyStateConflictException::for('split_requires_more_points');
                }
            }

            // Parent lot allocations in FIFO (insertion) order; carved greedily
            // so earlier children take earlier lots, exactly as a fresh
            // reserveFromLots() would have.
            $parentAllocations = $reservation->allocations()->orderBy('id')->get()->values();
            $cursor = 0;
            $lotRemaining = $parentAllocations->isNotEmpty() ? (int) $parentAllocations[0]->points : 0;

            $childIds = [];

            foreach ($legs as $index => $leg) {
                $points = $pointShares[$index];
                if ($points <= 0) {
                    continue; // this order absorbed no loyalty points
                }

                $child = LoyaltyRedemptionReservation::query()->create([
                    'tenant_id' => $tenantId,
                    'public_id' => (string) Str::uuid(),
                    'loyalty_account_id' => $reservation->loyalty_account_id,
                    'cart_id' => $reservation->cart_id,
                    'order_id' => $leg['order_id'],
                    'program_version_id' => $reservation->program_version_id,
                    'currency_id' => $reservation->currency_id,
                    'requested_points' => $points,
                    'reserved_points' => $points,
                    'value_minor' => $valueShares[$index],
                    'status' => LoyaltyReservationStatus::ACTIVE->value,
                    'idempotency_key' => 'split:'.$reservation->id.':'.$leg['order_id'],
                    'policy_checksum' => $reservation->policy_checksum,
                    'expires_at' => $reservation->expires_at,
                    'metadata' => ['parent_reservation_id' => (int) $reservation->id],
                ]);

                $need = $points;
                while ($need > 0) {
                    if ($cursor >= $parentAllocations->count()) {
                        // Parent allocations do not cover its reserved points —
                        // a projection drift this split must not paper over.
                        throw new LoyaltyStateConflictException(trans('loyalty::app.reservation_not_active'));
                    }
                    if ($lotRemaining <= 0) {
                        $cursor++;
                        $lotRemaining = $cursor < $parentAllocations->count() ? (int) $parentAllocations[$cursor]->points : 0;

                        continue;
                    }

                    $take = min($need, $lotRemaining);
                    LoyaltyReservationAllocation::query()->create([
                        'tenant_id' => $tenantId,
                        'reservation_id' => $child->id,
                        'point_lot_id' => $parentAllocations[$cursor]->point_lot_id,
                        'points' => $take,
                    ]);
                    $need -= $take;
                    $lotRemaining -= $take;
                }

                $childIds[] = (int) $child->id;
            }

            // Parent's points now live on its children: no account or lot
            // projection change (children sum to the parent). SPLIT is
            // terminal, so the expiry sweep and findActiveForCart skip it.
            $reservation->update([
                'status' => LoyaltyReservationStatus::SPLIT->value,
                'metadata' => array_merge((array) ($reservation->metadata ?? []), [
                    'split_into' => $childIds,
                    'split_at' => now()->toIso8601String(),
                ]),
            ]);
        }, 3);
    }

    public function consume(int $tenantId, int $orderId, string $idempotencyKey, array $items = []): OrderLoyaltyRedemptionResult
    {
        return DB::transaction(function () use ($tenantId, $orderId, $idempotencyKey, $items): OrderLoyaltyRedemptionResult {
            // Idempotent replay: return prior consumed redemption.
            $priorRedemption = $this->reservations->findOrderRedemptionByReservation(
                $tenantId,
                $this->reservations->findActiveForOrder($tenantId, $orderId)?->id ?? 0
            );
            if ($priorRedemption !== null) {
                return $this->toOrderResult($priorRedemption, wasReplay: true);
            }

            $reservation = $this->reservations->findActiveForOrder($tenantId, $orderId)
                ?? $this->reservations->queryForTenant($tenantId)
                    ->where('order_id', $orderId)
                    ->latest('id')->first();
            if ($reservation === null) {
                return new OrderLoyaltyRedemptionResult(0, '0.00', '', wasReplay: false);
            }
            // Real purchase locks precede account/reservation locks; a retained handoff
            // never makes an expired authorization valid again.
            $this->holdGuard->isProtected($tenantId, $orderId);
            $account = $this->accounts->lockById($tenantId, $reservation->loyalty_account_id)
                ?? throw new LoyaltyStateConflictException(trans('loyalty::app.reservation_not_active'));
            $reservation = $this->reservations->findByPublicId($tenantId, $reservation->public_id, lock: true)
                ?? throw new LoyaltyStateConflictException(trans('loyalty::app.reservation_not_active'));

            if ($reservation->status !== LoyaltyReservationStatus::ACTIVE) {
                // Already terminal — return the existing redemption if any.
                $existing = $this->reservations->findOrderRedemptionByReservation($tenantId, $reservation->id);
                if ($existing !== null) {
                    return $this->toOrderResult($existing, wasReplay: true);
                }
                throw new LoyaltyStateConflictException(trans('loyalty::app.reservation_not_active'));
            }

            if ($reservation->expires_at->lte(now()) || $account->status !== LoyaltyAccountStatus::ACTIVE
                || (int) $account->points_balance < (int) $account->reserved_points
                || (int) $account->reserved_points < (int) $reservation->reserved_points) {
                throw LoyaltyStateConflictException::for('reservation_not_active');
            }

            // Lock the account for the terminal transition.
            $points = $reservation->reserved_points;
            $valueMinor = (int) $reservation->value_minor;
            if ($points <= 0 || $valueMinor <= 0) {
                throw LoyaltyStateConflictException::for('reservation_not_active');
            }

            // Consume lots.
            $this->lots->consumeAllocations($tenantId, $reservation->id);

            // Post the redemption debit ledger entry.
            $transaction = $this->ledgerService->post(
                tenantId: $tenantId,
                accountId: $account->id,
                type: LoyaltyTransactionType::REDEMPTION_DEBIT,
                signedPoints: -$points,
                idempotencyKey: 'redeem:consume:'.$idempotencyKey,
                sourceEventKey: 'redeem:consume:'.$reservation->id,
                programVersionId: $reservation->program_version_id,
                context: [
                    'reference_type' => 'order',
                    'reference_id' => $orderId,
                ],
            );

            // Flip reservation to consumed (one terminal transition).
            $reservation->update([
                'status' => LoyaltyReservationStatus::CONSUMED->value,
                'order_id' => $orderId,
                'consumed_at' => now(),
            ]);

            // Reduce reserved_points projection.
            LoyaltyAccount::query()
                ->where('tenant_id', $tenantId)
                ->whereKey($account->id)
                ->update([
                    'reserved_points' => DB::raw('GREATEST(reserved_points - '.$points.', 0)'),
                    'lock_version' => DB::raw('lock_version + 1'),
                ]);

            // Persist the consumed order redemption.
            $orderRedemption = OrderLoyaltyRedemption::query()->create([
                'tenant_id' => $tenantId,
                'public_id' => (string) Str::uuid(),
                'order_id' => $orderId,
                'loyalty_account_id' => $account->id,
                'reservation_id' => $reservation->id,
                'redemption_transaction_id' => $transaction->id,
                'program_version_id' => $reservation->program_version_id,
                'currency_id' => $reservation->currency_id,
                'points' => $points,
                'value_minor' => $valueMinor,
                'restored_points' => 0,
                'restored_value_minor' => 0,
                'status' => 1, // consumed
            ]);

            $allocationRows = $this->allocationService->distributeAcrossItems(
                Money::fromMinor($valueMinor),
                $points,
                $items,
            );
            foreach ($allocationRows as $index => $allocation) {
                OrderLoyaltyRedemptionAllocation::query()->create([
                    'tenant_id' => $tenantId,
                    'order_loyalty_redemption_id' => $orderRedemption->id,
                    'order_item_id' => $allocation['order_item_id'],
                    'vendor_id' => $allocation['vendor_id'],
                    'points' => $allocation['points'],
                    'value_minor' => $allocation['value_minor'],
                    'restored_points' => 0,
                    'restored_value_minor' => 0,
                    'original_quantity' => $allocation['original_quantity'],
                    'restored_quantity' => 0,
                    'allocation_order' => $index + 1,
                ]);
            }
            if ($allocationRows !== []) {
                DB::afterCommit(fn () => event(new LoyaltyAllocationRecorded(
                    $tenantId,
                    $orderId,
                    $orderRedemption->public_id,
                    $allocationRows,
                )));
            }

            return $this->toOrderResult($orderRedemption);
        }, 3);
    }

    public function releaseOrder(int $tenantId, int $orderId, string $idempotencyKey): void
    {
        DB::transaction(function () use ($tenantId, $orderId): void {
            $candidate = $this->reservations->findActiveForOrder($tenantId, $orderId);
            if ($candidate !== null) {
                if ($this->holdGuard->isProtected($tenantId, $orderId)) {
                    throw new LoyaltyStateConflictException(trans('loyalty::app.physical_hold_protected'));
                }
                $this->accounts->lockById($tenantId, $candidate->loyalty_account_id);
                $reservation = $this->reservations->findByPublicId($tenantId, $candidate->public_id, lock: true);
                if ($reservation !== null) {
                    $this->releaseReservation($tenantId, $reservation, (string) $orderId);
                }
            }
        }, 3);
    }

    /**
     * Idempotent expiry of stale active reservations (called by the scheduled job).
     */
    public function expireStaleReservations(int $tenantId): void
    {
        $batch = (int) config('loyalty.expiry_batch_size', 500);
        LoyaltyRedemptionReservation::query()
            ->where('tenant_id', $tenantId)
            ->where('status', LoyaltyReservationStatus::ACTIVE->value)
            ->where('expires_at', '<=', now())
            ->select(['id', 'public_id'])
            ->chunkById($batch, function ($rows) use ($tenantId): void {
                foreach ($rows as $row) {
                    DB::transaction(function () use ($tenantId, $row): void {
                        $candidate = $this->reservations->findByPublicId($tenantId, $row->public_id);
                        if ($candidate !== null) {
                            if ($candidate->order_id !== null && $this->holdGuard->isProtected($tenantId, (int) $candidate->order_id)) {
                                return;
                            }
                            $this->accounts->lockById($tenantId, $candidate->loyalty_account_id);
                            $reservation = $this->reservations->findByPublicId($tenantId, $row->public_id, lock: true);
                        } else {
                            $reservation = null;
                        }
                        if ($reservation && (string) $reservation->order_id === (string) $candidate?->order_id && $reservation->status === LoyaltyReservationStatus::ACTIVE && $reservation->expires_at->isPast()) {
                            $this->expireReservation($tenantId, $reservation);
                        }
                    }, 3);
                }
            });
    }

    /**
     * Validate split legs: distinct positive order ids, non-negative
     * major-unit values.
     *
     * @return list<array{order_id: int, value: string}>
     */
    private function normalizeSplitLegs(array $legs): array
    {
        $seen = [];
        $normalized = [];
        foreach ($legs as $leg) {
            $orderId = (int) ($leg['order_id'] ?? 0);
            $value = (string) ($leg['value'] ?? '0.00');
            if ($orderId <= 0 || isset($seen[$orderId]) || ! is_numeric($value) || bccomp($value, '0.00', 2) < 0) {
                throw new LoyaltyStateConflictException(trans('loyalty::app.reservation_not_active'));
            }
            $seen[$orderId] = true;
            $normalized[] = ['order_id' => $orderId, 'value' => bcadd($value, '0', 2)];
        }

        return $normalized;
    }

    /**
     * Largest-remainder apportionment of an integer total across weights:
     * floors first, then hands the leftover units to the largest fractional
     * remainders (ties → earlier index). Always sums exactly to `$total`.
     * All-zero weights split evenly.
     *
     * @param  list<int>  $weights
     * @return list<int>
     */
    private function largestRemainder(int $total, array $weights): array
    {
        $count = count($weights);
        if ($count === 0 || $total <= 0) {
            return array_fill(0, $count, 0);
        }

        $weightSum = array_sum($weights);
        if ($weightSum <= 0) {
            $weights = array_fill(0, $count, 1);
            $weightSum = $count;
        }

        $shares = [];
        $remainders = [];
        $allocated = 0;
        foreach ($weights as $index => $weight) {
            $exact = $total * $weight;              // integer math, no floats
            $floor = intdiv($exact, $weightSum);
            $shares[$index] = $floor;
            $remainders[$index] = $exact - $floor * $weightSum;
            $allocated += $floor;
        }

        $leftover = $total - $allocated;
        if ($leftover > 0) {
            $order = array_keys($remainders);
            usort($order, static fn (int $a, int $b): int => $remainders[$b] <=> $remainders[$a] ?: $a <=> $b);
            foreach (array_slice($order, 0, $leftover) as $index) {
                $shares[$index]++;
            }
        }

        return $shares;
    }

    /** Release cart authorizations only; attached purchase funding remains protected. */
    public function releaseAccountReservationsForClawback(int $tenantId, int $accountId): array
    {
        $this->accounts->lockById($tenantId, $accountId) ?? throw new \RuntimeException('Loyalty account not found.');
        $released = [];
        $reservations = $this->reservations->queryForTenant($tenantId)->where('loyalty_account_id', $accountId)->whereNull('order_id')
            ->where('status', LoyaltyReservationStatus::ACTIVE->value)->orderBy('id')->lockForUpdate()->get();
        foreach ($reservations as $reservation) {
            $this->releaseReservation($tenantId, $reservation);
            $released[] = (int) $reservation->id;
        }

        return $released;
    }

    private function releaseReservation(int $tenantId, LoyaltyRedemptionReservation $reservation, ?string $orderId = null): void
    {
        if ($reservation->status !== LoyaltyReservationStatus::ACTIVE) {
            return;
        }
        $this->lots->restoreAllocations($tenantId, $reservation->id);
        $reservation->update([
            'status' => LoyaltyReservationStatus::RELEASED->value,
            'released_at' => now(),
            'order_id' => $orderId ?? $reservation->order_id,
        ]);
        LoyaltyAccount::query()
            ->where('tenant_id', $tenantId)
            ->whereKey($reservation->loyalty_account_id)
            ->update([
                'reserved_points' => DB::raw('GREATEST(reserved_points - '.$reservation->reserved_points.', 0)'),
                'lock_version' => DB::raw('lock_version + 1'),
            ]);
    }

    private function expireReservation(int $tenantId, LoyaltyRedemptionReservation $reservation): void
    {
        if ($reservation->status !== LoyaltyReservationStatus::ACTIVE) {
            return;
        }
        $this->lots->restoreAllocations($tenantId, $reservation->id);
        $reservation->update([
            'status' => LoyaltyReservationStatus::EXPIRED->value,
            'expired_at' => now(),
        ]);
        LoyaltyAccount::query()
            ->where('tenant_id', $tenantId)
            ->whereKey($reservation->loyalty_account_id)
            ->update([
                'reserved_points' => DB::raw('GREATEST(reserved_points - '.$reservation->reserved_points.', 0)'),
                'lock_version' => DB::raw('lock_version + 1'),
            ]);
    }

    private function toResult(LoyaltyRedemptionReservation $reservation, string $cartTotal, bool $wasReplay = false): RedemptionReservationResult
    {
        // Eager-load through the tenant-scoped relation: an unscoped
        // `LoyaltyPointLot::find()` per allocation was both an N+1 and a
        // cross-tenant read of another tenant's lot public id.
        $reservation->loadMissing('allocations.pointLot');
        $allocations = $reservation->allocations
            ->map(fn ($a) => new ReservationAllocationSummary(
                lotPublicId: $a->pointLot?->tenant_id === $reservation->tenant_id
                    ? (string) $a->pointLot->public_id
                    : '',
                points: (int) $a->points,
            ))->all();

        return new RedemptionReservationResult(
            reservationPublicId: $reservation->public_id,
            reservedPoints: (int) $reservation->reserved_points,
            reservedValue: Money::fromMinor((int) $reservation->value_minor),
            expiresAt: $reservation->expires_at?->toIso8601String() ?? '',
            payableRemainder: bcsub($cartTotal, Money::fromMinor((int) $reservation->value_minor), 2),
            allocations: $allocations,
            wasReplay: $wasReplay,
        );
    }

    private function toOrderResult(OrderLoyaltyRedemption $redemption, bool $wasReplay = false): OrderLoyaltyRedemptionResult
    {
        return new OrderLoyaltyRedemptionResult(
            points: (int) $redemption->points,
            value: Money::fromMinor((int) $redemption->value_minor),
            orderRedemptionPublicId: $redemption->public_id,
            wasReplay: $wasReplay,
        );
    }

    /** @return array{points: int, value: string}|null */
    public function cartRedemptionSummary(int $tenantId, int $cartId): ?array
    {
        $reservation = $this->reservations->findActiveForCart($tenantId, $cartId);
        if ($reservation === null || $reservation->expires_at->lte(now())) {
            return null;
        }

        return [
            'points' => (int) $reservation->requested_points,
            'value' => Money::fromMinor((int) $reservation->value_minor),
        ];
    }
}
