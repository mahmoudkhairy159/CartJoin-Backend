<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Loyalty\App\Contracts\LoyaltyAccountRepositoryInterface;
use Modules\Loyalty\App\Contracts\LoyaltyCheckoutInterface;
use Modules\Loyalty\App\Contracts\LoyaltyLedgerRepositoryInterface;
use Modules\Loyalty\App\Contracts\LoyaltyReservationRepositoryInterface;
use Modules\Loyalty\App\DTOs\OrderLoyaltyRedemptionResult;
use Modules\Loyalty\App\DTOs\RedemptionPreviewResult;
use Modules\Loyalty\App\DTOs\RedemptionReservationResult;
use Modules\Loyalty\App\DTOs\ReservationAllocationSummary;
use Modules\Loyalty\App\Enums\LoyaltyReservationStatus;
use Modules\Loyalty\App\Enums\LoyaltyTransactionType;
use Modules\Loyalty\App\Exceptions\LoyaltyIneligibleException;
use Modules\Loyalty\App\Exceptions\LoyaltyStateConflictException;
use Modules\Loyalty\App\Models\LoyaltyRedemptionReservation;
use Modules\Loyalty\App\Models\OrderLoyaltyRedemption;

/**
 * Atomic checkout redemption: side-effect-free preview, lot-backed reservation,
 * exact terminal consume/release/expire. Account is locked first, then FIFO
 * lots, within one DB transaction. One terminal transition per reservation.
 */
final class LoyaltyRedemptionService implements LoyaltyCheckoutInterface
{
    public function __construct(
        private LoyaltyAccountRepositoryInterface $accounts,
        private LoyaltyLedgerRepositoryInterface $ledger,
        private LoyaltyReservationRepositoryInterface $reservations,
        private LoyaltyEligibilityService $eligibility,
        private LoyaltyLotAllocationService $lots,
        private LoyaltyLedgerService $ledgerService,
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
            $prior = $this->reservations->findActiveForCart($tenantId, $cartId);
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
                'value_minor' => $preview->applicableValue,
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

            return $this->toResult($reservation, $cartTotal);
        }, 3);
    }

    public function releaseCart(int $tenantId, int $cartId, string $idempotencyKey): void
    {
        DB::transaction(function () use ($tenantId, $cartId): void {
            $reservation = $this->reservations->findActiveForCart($tenantId, $cartId);
            if ($reservation !== null) {
                $this->releaseReservation($tenantId, $reservation);
            }
        }, 3);
    }

    public function consume(int $tenantId, int $orderId, string $idempotencyKey): OrderLoyaltyRedemptionResult
    {
        return DB::transaction(function () use ($tenantId, $orderId, $idempotencyKey): OrderLoyaltyRedemptionResult {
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
            $account = $this->accounts->lockById($tenantId, $reservation->loyalty_account_id);
            $points = $reservation->reserved_points;
            $value = (string) $reservation->value_minor;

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
                'value_minor' => $value,
                'restored_points' => 0,
                'restored_value_minor' => '0.00',
                'status' => 1, // consumed
            ]);

            return $this->toOrderResult($orderRedemption);
        }, 3);
    }

    public function releaseOrder(int $tenantId, int $orderId, string $idempotencyKey): void
    {
        DB::transaction(function () use ($tenantId, $orderId): void {
            $reservation = $this->reservations->findActiveForOrder($tenantId, $orderId);
            if ($reservation !== null) {
                $this->releaseReservation($tenantId, $reservation, (string) $orderId);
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
                    $reservation = $this->reservations->findByPublicId($tenantId, $row->public_id, lock: true);
                    if ($reservation && $reservation->status === LoyaltyReservationStatus::ACTIVE) {
                        DB::transaction(fn () => $this->expireReservation($tenantId, $reservation), 3);
                    }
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
        $allocations = $reservation->allocations->map(fn ($a) => new ReservationAllocationSummary(
            lotPublicId: \Modules\Loyalty\App\Models\LoyaltyPointLot::find($a->point_lot_id)?->public_id ?? '',
            points: (int) $a->points,
        ))->all();

        return new RedemptionReservationResult(
            reservationPublicId: $reservation->public_id,
            reservedPoints: (int) $reservation->reserved_points,
            reservedValue: (string) $reservation->value_minor,
            expiresAt: $reservation->expires_at?->toIso8601String() ?? '',
            payableRemainder: bcsub($cartTotal, (string) $reservation->value_minor, 2),
            allocations: $allocations,
            wasReplay: $wasReplay,
        );
    }

    private function toOrderResult(OrderLoyaltyRedemption $redemption, bool $wasReplay = false): OrderLoyaltyRedemptionResult
    {
        return new OrderLoyaltyRedemptionResult(
            points: (int) $redemption->points,
            value: (string) $redemption->value_minor,
            orderRedemptionPublicId: $redemption->public_id,
            wasReplay: $wasReplay,
        );
    }
}
