<?php

declare(strict_types=1);

namespace Modules\Coupon\App\Services;

use Illuminate\Support\Facades\DB;
use Modules\Coupon\App\Contracts\CouponPriceResolverInterface;
use Modules\Coupon\App\Contracts\CouponRedemptionRepositoryInterface;
use Modules\Coupon\App\Contracts\CouponRedemptionServiceInterface;
use Modules\Coupon\App\Contracts\CouponRepositoryInterface;
use Modules\Coupon\App\DTOs\CouponCartContext;
use Modules\Coupon\App\DTOs\CouponDiscountResult;
use Modules\Coupon\App\DTOs\CouponRedemptionResult;
use Modules\Coupon\App\Enums\CouponRedemptionStatus;
use Modules\Coupon\App\Enums\CouponRejectionReason;
use Modules\Coupon\App\Models\CouponRedemption;
use Modules\Invoice\App\Enums\InvoiceStatus;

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
        private readonly CouponRepositoryInterface $couponRepository,
        private readonly CouponRedemptionRepositoryInterface $redemptionRepository,
        private readonly CouponPriceResolverInterface $resolver,
    ) {}

    public function reserveForInvoice(
        int $tenantId,
        int $userId,
        int $invoiceId,
        CouponDiscountResult $quote,
        int $currencyId,
    ): CouponRedemptionResult {
        if (! $quote->eligible || $quote->couponId === null) {
            return CouponRedemptionResult::refused($quote->reason ?? CouponRejectionReason::NOT_FOUND);
        }

        return DB::transaction(function () use ($tenantId, $userId, $invoiceId, $quote, $currencyId): CouponRedemptionResult {
            // Checkout takes this same lock before pricing, as does coupon
            // management before changing the terms an invoice can redeem.
            $this->couponRepository->lockTenant($tenantId);
            $invoice = $this->redemptionRepository->lockedInvoice($tenantId, $invoiceId, $userId, $currencyId);

            if ($invoice === null) {
                return CouponRedemptionResult::refused(CouponRejectionReason::NOT_FOUND);
            }

            $existing = $this->redemptionRepository->invoiceReservation($tenantId, $invoiceId);
            if ($existing !== null) {
                if ((int) $existing->coupon_id !== $quote->couponId || (int) $existing->user_id !== $userId
                    || ($existing->currency_id !== null && (int) $existing->currency_id !== $currencyId)) {
                    return CouponRedemptionResult::refused(CouponRejectionReason::NOT_FOUND);
                }

                return $this->storedResult($existing);
            }

            if (! in_array((int) $invoice->status, InvoiceStatus::cancellableValues(), true)) {
                return CouponRedemptionResult::refused(CouponRejectionReason::NOT_FOUND);
            }

            $coupon = $this->couponRepository->lockCoupon($tenantId, $quote->couponId);
            if ($coupon === null || $coupon->code !== $quote->code) {
                return CouponRedemptionResult::refused(CouponRejectionReason::NOT_FOUND);
            }

            if (! $coupon->is_active) {
                return CouponRedemptionResult::refused(CouponRejectionReason::INACTIVE);
            }

            $time = now();
            if ($coupon->starts_at !== null && $coupon->starts_at->gt($time)) {
                return CouponRedemptionResult::refused(CouponRejectionReason::NOT_STARTED);
            }
            if ($coupon->ends_at !== null && $coupon->ends_at->lt($time)) {
                return CouponRedemptionResult::refused(CouponRejectionReason::EXPIRED);
            }

            if ($coupon->usage_limit_per_user !== null
                && $this->redemptionRepository->countConsumingForUser($quote->couponId, $userId, $tenantId, lock: true) >= (int) $coupon->usage_limit_per_user) {
                return CouponRedemptionResult::refused(CouponRejectionReason::PER_USER_LIMIT_REACHED);
            }

            if ($coupon->first_order_only && ($this->redemptionRepository->hasPaidPurchase($tenantId, $userId)
                || $this->redemptionRepository->hasFirstOrderReservation($tenantId, $userId, lock: true))) {
                return CouponRedemptionResult::refused(CouponRejectionReason::FIRST_ORDER_ONLY);
            }

            if (! $this->couponRepository->claimUsageSlot($tenantId, $quote->couponId)) {
                return CouponRedemptionResult::refused(CouponRejectionReason::USAGE_LIMIT_REACHED);
            }

            $redemption = $this->redemptionRepository->recordPending($tenantId, $quote->couponId, [
                'user_id' => $userId,
                'invoice_id' => $invoiceId,
                'currency_id' => $currencyId,
                'coupon_code' => $quote->code,
                'discount_amount' => $quote->totalDiscountAmount(),
                'shipping_discount_amount' => $quote->shippingDiscountAmount,
                'first_order_only' => $coupon->first_order_only,
            ]);

            return $this->storedResult($redemption);
        });
    }

    public function reconcileForInvoice(int $tenantId, int $invoiceId): void
    {
        DB::transaction(function () use ($tenantId, $invoiceId): void {
            $this->couponRepository->lockTenant($tenantId);
            $invoice = $this->redemptionRepository->lockedInvoice($tenantId, $invoiceId);
            if ($invoice === null) {
                return;
            }

            $redemptions = $this->redemptionRepository->pendingForInvoice($tenantId, $invoiceId);
            if ($redemptions->isEmpty()) {
                return;
            }

            $status = (int) $invoice->status;
            $settled = $invoice->paid_at !== null || in_array($status, [
                InvoiceStatus::PAID->value, InvoiceStatus::CREDITED->value, InvoiceStatus::PARTIALLY_CREDITED->value,
            ], true);
            if ($settled || $this->redemptionRepository->hasCapture($tenantId, $invoiceId)) {
                foreach ($redemptions as $redemption) {
                    $this->reconcileCapturedInvoiceRedemption($redemption, $settled || $status === InvoiceStatus::CANCELLED->value);
                }

                return;
            }

            if ($status !== InvoiceStatus::CANCELLED->value) {
                return;
            }

            // A provider callback or manual payment decision can still
            // settle an open attempt. Keep the reservation until it resolves.
            if ($this->redemptionRepository->hasOpenAttempt($tenantId, $invoiceId)) {
                return;
            }

            foreach ($redemptions as $redemption) {
                $this->release($redemption);
            }
        });
    }

    private function reconcileCapturedInvoiceRedemption(CouponRedemption $redemption, bool $terminal): void
    {
        if ($redemption->invoice_id === null) {
            $this->confirm($redemption);

            return;
        }

        if ($this->redemptionRepository->hasPaidBeneficiary($redemption)) {
            $this->confirm($redemption);

            return;
        }

        // An unrelated seller's payment spends no use. Wait for a known
        // terminal invoice and a complete set of cancelled beneficiaries.
        if ($terminal && $this->redemptionRepository->allBeneficiariesCancelled($redemption)) {
            $this->release($redemption);
        }
    }

    public function redeem(
        string $code,
        CouponCartContext $context,
        ?int $orderId = null,
    ): CouponRedemptionResult {
        $code = strtoupper(trim($code));

        return DB::transaction(function () use ($code, $context, $orderId): CouponRedemptionResult {
            $coupon = $this->couponRepository->findByTenantAndCode($context->tenantId, $code, lock: true);

            if ($coupon !== null && $orderId !== null) {
                $existing = $this->redemptionRepository->findForOrder($context->tenantId, (int) $coupon->id, $orderId);
                if ($existing !== null) {
                    return (int) $existing->user_id === (int) $context->userId
                        ? $this->storedResult($existing)
                        : CouponRedemptionResult::refused(CouponRejectionReason::NOT_FOUND);
                }
            }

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

            if ($redemption === null) {
                return CouponRedemptionResult::refused(CouponRejectionReason::USAGE_LIMIT_REACHED);
            }

            return $this->storedResult($redemption);
        });
    }

    public function recordPending(
        int $couponId,
        int $tenantId,
        ?int $userId,
        ?int $orderId,
        string $discountAmount,
    ): ?CouponRedemption {
        return DB::transaction(function () use ($couponId, $tenantId, $userId, $orderId, $discountAmount): ?CouponRedemption {
            $coupon = $this->couponRepository->lockCoupon($tenantId, $couponId);
            if ($coupon === null) {
                return null;
            }

            if ($orderId !== null) {
                $existing = $this->redemptionRepository->findForOrder($tenantId, $couponId, $orderId);
                if ($existing !== null) {
                    if ((int) $existing->user_id !== (int) $userId || $existing->status === CouponRedemptionStatus::RELEASED->value) {
                        return null;
                    }

                    return $existing;
                }
            }

            if (! $this->couponRepository->claimUsageSlot($tenantId, $couponId)) {
                return null;
            }

            return $this->redemptionRepository->recordPending($tenantId, $couponId, [
                'user_id' => $userId,
                'order_id' => $orderId,
                'coupon_code' => $coupon->code,
                'discount_amount' => $discountAmount,
                'first_order_only' => $orderId !== null && $coupon->first_order_only,
            ]);
        });
    }

    public function confirm(CouponRedemption $redemption): CouponRedemption
    {
        $this->redemptionRepository->confirmPending($redemption);

        return $this->redemptionRepository->refreshed($redemption);
    }

    public function release(CouponRedemption $redemption): CouponRedemption
    {
        return DB::transaction(function () use ($redemption): CouponRedemption {
            $tenantId = (int) $redemption->tenant_id;
            $couponId = (int) $redemption->coupon_id;
            $this->couponRepository->lockCoupon($tenantId, $couponId);

            if ($this->redemptionRepository->releasePending($redemption)) {
                $this->couponRepository->releaseUsageSlot($tenantId, $couponId);
            }

            return $this->redemptionRepository->refreshed($redemption);
        });
    }

    private function storedResult(CouponRedemption $redemption): CouponRedemptionResult
    {
        if ($redemption->status === CouponRedemptionStatus::RELEASED->value) {
            return CouponRedemptionResult::refused(CouponRejectionReason::USAGE_LIMIT_REACHED);
        }

        return CouponRedemptionResult::redeemed($redemption, (string) $redemption->discount_amount);
    }
}
