<?php

declare(strict_types=1);

namespace Modules\Coupon\App\Services;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Modules\Coupon\App\Contracts\CouponPriceResolverInterface;
use Modules\Coupon\App\Contracts\CouponRedemptionServiceInterface;
use Modules\Coupon\App\DTOs\CouponCartContext;
use Modules\Coupon\App\DTOs\CouponRedemptionResult;
use Modules\Coupon\App\Enums\CouponRedemptionStatus;
use Modules\Coupon\App\Enums\CouponRejectionReason;
use Modules\Coupon\App\Models\Coupon;
use Modules\Coupon\App\Models\CouponRedemption;
use Modules\Coupon\App\Repositories\CouponRedemptionRepository;
use Modules\Coupon\App\Repositories\CouponRepository;

/**
 * REQ-042-004 — pending → confirmed → released.
 *
 * The usage counter is claimed atomically at `pending` (not at `confirmed`),
 * so a coupon at its last remaining use cannot be handed to two customers
 * placing orders at the same moment. `released` gives the slot back.
 */
class CouponRedemptionService implements CouponRedemptionServiceInterface
{
    public function __construct(
        private readonly CouponRepository $couponRepository,
        private readonly CouponRedemptionRepository $redemptionRepository,
        private readonly CouponPriceResolverInterface $resolver,
    ) {}

    /**
     * Re-validate, then redeem. See the interface docblock for why the
     * re-validation is not optional.
     */
    public function redeem(
        string $code,
        CouponCartContext $context,
        ?int $orderId = null,
    ): CouponRedemptionResult {
        $code = strtoupper(trim($code));

        return DB::transaction(function () use ($code, $context, $orderId) {
            // Serialise concurrent redemptions of the same coupon so the
            // per-user cap check below cannot interleave with another
            // order's insert. (No-op on SQLite, which serialises writes
            // anyway.)
            Coupon::withoutActiveScope()
                ->where('tenant_id', $context->tenantId)
                ->where('code', $code)
                ->lockForUpdate()
                ->first();

            // The full rulebook runs again here against the CURRENT cart —
            // not against whatever the cart was quoted at.
            $verdict = $this->resolver->resolveForCart($code, $context);

            if (! $verdict->eligible) {
                return CouponRedemptionResult::refused(
                    $verdict->reason ?? CouponRejectionReason::NOT_FOUND
                );
            }

            $redemption = $this->recordPending(
                (int) $verdict->couponId,
                $context->tenantId,
                $context->userId,
                $orderId,
                $verdict->totalDiscountAmount(),
            );

            // recordPending returns null only when a concurrent redemption
            // took the last slot between the check above and the claim.
            if ($redemption === null) {
                return CouponRedemptionResult::refused(CouponRejectionReason::USAGE_LIMIT_REACHED);
            }

            return CouponRedemptionResult::redeemed($redemption, $verdict->totalDiscountAmount());
        });
    }

    public function recordPending(
        int $couponId,
        int $tenantId,
        ?int $userId,
        ?int $orderId,
        string $discountAmount,
    ): ?CouponRedemption {
        return DB::transaction(function () use ($couponId, $tenantId, $userId, $orderId, $discountAmount) {
            // Idempotency: a retried placement for the same order must not
            // claim a second usage slot. The unique index on
            // (coupon_id, order_id) is the real guard; this is the fast path.
            if ($orderId !== null) {
                $existing = $this->redemptionRepository->findForOrder($couponId, $orderId);

                if ($existing !== null) {
                    return $existing;
                }
            }

            // Single-statement conditional UPDATE: the cap check and the
            // increment cannot interleave, so the coupon can never be
            // over-redeemed under concurrency.
            if (! $this->couponRepository->claimUsageSlot($tenantId, $couponId)) {
                return null;
            }

            try {
                return CouponRedemption::create([
                    'coupon_id' => $couponId,
                    'tenant_id' => $tenantId,
                    'user_id' => $userId,
                    'order_id' => $orderId,
                    'discount_amount' => $discountAmount,
                    'status' => CouponRedemptionStatus::PENDING->value,
                ]);
            } catch (UniqueConstraintViolationException $e) {
                // Lost a race on (coupon_id, order_id): another request
                // already recorded this order's redemption. Give back the
                // slot we just claimed and return theirs.
                $this->couponRepository->releaseUsageSlot($tenantId, $couponId);

                return $orderId !== null
                    ? $this->redemptionRepository->findForOrder($couponId, $orderId)
                    : null;
            }
        });
    }

    public function confirm(CouponRedemption $redemption): CouponRedemption
    {
        // The slot was already claimed at `pending`, so confirming only moves
        // the status — the counter must not be incremented a second time.
        if ($redemption->status === CouponRedemptionStatus::PENDING->value) {
            $redemption->forceFill([
                'status' => CouponRedemptionStatus::CONFIRMED->value,
                'confirmed_at' => now(),
            ])->save();
        }

        return $redemption->refresh();
    }

    public function release(CouponRedemption $redemption): CouponRedemption
    {
        return DB::transaction(function () use ($redemption) {
            // Releasing an already-released redemption is a no-op: giving the
            // slot back twice would inflate the coupon's remaining uses.
            if ($redemption->status === CouponRedemptionStatus::RELEASED->value) {
                return $redemption;
            }

            $redemption->forceFill([
                'status' => CouponRedemptionStatus::RELEASED->value,
                'released_at' => now(),
            ])->save();

            $this->couponRepository->releaseUsageSlot((int) $redemption->tenant_id, (int) $redemption->coupon_id);

            return $redemption->refresh();
        });
    }
}
