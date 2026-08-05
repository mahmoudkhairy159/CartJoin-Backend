<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Loyalty\App\Repositories\LoyaltyAccountRepository;
use Modules\Loyalty\App\Contracts\LoyaltyCheckoutInterface;
use Modules\Loyalty\App\Repositories\LoyaltyLedgerRepository;
use Modules\Loyalty\App\Repositories\LoyaltyReservationRepository;
use Modules\Loyalty\App\DTOs\OrderLoyaltyRedemptionResult;
use Modules\Loyalty\App\DTOs\RedemptionPreviewResult;
use Modules\Loyalty\App\DTOs\RedemptionReservationResult;
use Modules\Loyalty\App\DTOs\ReservationAllocationSummary;
use Modules\Loyalty\App\Enums\LoyaltyReservationStatus;
use Modules\Loyalty\App\Enums\LoyaltyTransactionType;
use Modules\Loyalty\App\Exceptions\LoyaltyIneligibleException;
use Modules\Loyalty\App\Exceptions\LoyaltyStateConflictException;
use Modules\Loyalty\App\Exceptions\IdempotencyConflictException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Modules\Loyalty\App\Models\LoyaltyRedemptionReservation;
use Modules\Loyalty\App\Models\OrderLoyaltyRedemption;
use Modules\Loyalty\App\Models\OrderLoyaltyRedemptionAllocation;
use Modules\Loyalty\App\Support\Money;
use Modules\Loyalty\App\Events\PointsReserved;
use Modules\Loyalty\App\Events\LoyaltyAllocationRecorded;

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
                \Modules\Loyalty\App\Models\LoyaltyReservationAllocation::query()->create([
                    'tenant_id' => $tenantId,
                    'reservation_id' => $reservation->id,
                    'point_lot_id' => $alloc['lot']->id,
                    'points' => $alloc['points'],
                ]);
            }

            // Bump account reserved_points projection.
            \Modules\Loyalty\App\Models\LoyaltyAccount::query()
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
                if ($reservation !== null) {
                    $this->releaseReservation($tenantId, $reservation);
                }
            }
        }, 3);
    }

    public function activeAdjustmentForCart(int $tenantId, int $cartId): string
    {
        $reservation = $this->reservations->findActiveForCart($tenantId, $cartId);
        if ($reservation === null || $reservation->expires_at->isPast()) {
            return '0.00';
        }

        return Money::fromMinor((int) $reservation->value_minor);
    }

    public function attachOrder(int $tenantId, int $cartId, int $orderId): void
    {
        DB::transaction(function () use ($tenantId, $cartId, $orderId): void {
            $reservation = $this->reservations->findActiveForCart($tenantId, $cartId, lock: true);
            if ($reservation === null) {
                return;
            }

            if ($reservation->order_id !== null && (int) $reservation->order_id !== $orderId) {
                throw new LoyaltyStateConflictException(trans('loyalty::app.reservation_not_active'));
            }

            $reservation->update(['order_id' => $orderId]);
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

            // Lock the account for the terminal transition.
            $points = $reservation->reserved_points;
            $valueMinor = (int) $reservation->value_minor;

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
            \Modules\Loyalty\App\Models\LoyaltyAccount::query()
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
        \Modules\Loyalty\App\Models\LoyaltyRedemptionReservation::query()
            ->where('tenant_id', $tenantId)
            ->where('status', LoyaltyReservationStatus::ACTIVE->value)
            ->where('expires_at', '<=', now())
            ->select(['id', 'public_id'])
            ->chunkById($batch, function ($rows) use ($tenantId): void {
                foreach ($rows as $row) {
                    DB::transaction(function () use ($tenantId, $row): void {
                        $candidate = $this->reservations->findByPublicId($tenantId, $row->public_id);
                        if ($candidate !== null) {
                            $this->accounts->lockById($tenantId, $candidate->loyalty_account_id);
                            $reservation = $this->reservations->findByPublicId($tenantId, $row->public_id, lock: true);
                        } else {
                            $reservation = null;
                        }
                        if ($reservation && $reservation->status === LoyaltyReservationStatus::ACTIVE) {
                            $this->expireReservation($tenantId, $reservation);
                        }
                    }, 3);
                }
            });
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
        \Modules\Loyalty\App\Models\LoyaltyAccount::query()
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
        \Modules\Loyalty\App\Models\LoyaltyAccount::query()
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
}
