<?php

declare(strict_types=1);

namespace Modules\Coupon\App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Coupon\App\Contracts\CouponPriceResolverInterface;
use Modules\Coupon\App\Contracts\CouponRedemptionServiceInterface;
use Modules\Coupon\App\DTOs\CouponCartContext;
use Modules\Coupon\App\DTOs\CouponDiscountResult;
use Modules\Coupon\App\DTOs\CouponRedemptionResult;
use Modules\Coupon\App\Enums\CouponRedemptionStatus;
use Modules\Coupon\App\Enums\CouponRejectionReason;
use Modules\Coupon\App\Models\CouponRedemption;
use Modules\Coupon\App\Repositories\CouponRedemptionRepository;
use Modules\Coupon\App\Repositories\CouponRepository;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Enums\PaymentStatusCode;
use Modules\Payment\App\Enums\PaymentIntentStatusCode;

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
            DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first();
            $invoice = DB::table('invoices')->where('tenant_id', $tenantId)
                ->where('id', $invoiceId)->where('user_id', $userId)
                ->where('currency_id', $currencyId)->lockForUpdate()->first();

            if ($invoice === null) {
                return CouponRedemptionResult::refused(CouponRejectionReason::NOT_FOUND);
            }

            $existing = $this->redemptionRepository->forInvoice($tenantId, $invoiceId)->first();
            if ($existing !== null) {
                if ((int) $existing->coupon_id !== $quote->couponId || (int) $existing->user_id !== $userId) {
                    return CouponRedemptionResult::refused(CouponRejectionReason::NOT_FOUND);
                }

                return $this->storedResult($existing);
            }

            if (! in_array((int) $invoice->status, InvoiceStatus::cancellableValues(), true)) {
                return CouponRedemptionResult::refused(CouponRejectionReason::NOT_FOUND);
            }

            $coupon = $this->couponRepository->tenantQuery($tenantId)->whereKey($quote->couponId)->lockForUpdate()->first();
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

            $redemption = CouponRedemption::create([
                'coupon_id' => $quote->couponId,
                'tenant_id' => $tenantId,
                'user_id' => $userId,
                'invoice_id' => $invoiceId,
                'currency_id' => $currencyId,
                'coupon_code' => $quote->code,
                'discount_amount' => $quote->totalDiscountAmount(),
                'shipping_discount_amount' => $quote->shippingDiscountAmount,
                'first_order_only' => $coupon->first_order_only,
                'status' => CouponRedemptionStatus::PENDING->value,
            ]);

            return $this->storedResult($redemption);
        });
    }

    public function reconcileForInvoice(int $tenantId, int $invoiceId): void
    {
        DB::transaction(function () use ($tenantId, $invoiceId): void {
            DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first();
            $invoice = DB::table('invoices')->where('tenant_id', $tenantId)->where('id', $invoiceId)->lockForUpdate()->first();
            if ($invoice === null) {
                return;
            }

            $redemptions = $this->redemptionRepository->forInvoice($tenantId, $invoiceId)
                ->where('status', CouponRedemptionStatus::PENDING->value)->orderBy('coupon_id')->orderBy('id')->get();
            if ($redemptions->isEmpty()) {
                return;
            }

            $orders = DB::table('orders')->where('tenant_id', $tenantId)->where('invoice_id', $invoiceId)->select('id');
            $payments = DB::table('payments')->where('tenant_id', $tenantId)
                ->where(fn (Builder $query) => $query->where('invoice_id', $invoiceId)->orWhereIn('order_id', $orders));
            $status = (int) $invoice->status;
            $settled = $invoice->paid_at !== null || in_array($status, [
                InvoiceStatus::PAID->value, InvoiceStatus::CREDITED->value, InvoiceStatus::PARTIALLY_CREDITED->value,
            ], true);
            if ($settled || (clone $payments)->whereIn('status', [
                PaymentStatusCode::PAID->value, PaymentStatusCode::PARTIAL_REFUND->value, PaymentStatusCode::REFUNDED->value,
            ])->exists()) {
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
            if ($payments->whereIn('status', [
                PaymentStatusCode::PENDING->value, PaymentStatusCode::AWAITING_CONFIRMATION->value, PaymentStatusCode::PENDING_APPROVAL->value,
            ])->exists() || DB::table('payment_intents')->where('tenant_id', $tenantId)
                ->where(fn (Builder $query) => $query->where('invoice_id', $invoiceId)->orWhereIn('order_id', $orders))
                ->whereIn('status', [
                    PaymentIntentStatusCode::PENDING->value, PaymentIntentStatusCode::REQUIRES_ACTION->value, PaymentIntentStatusCode::PROCESSING->value,
                ])->exists()) {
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

        $benefiting = $this->redemptionRepository->benefitingOrders(
            (int) $redemption->tenant_id, (int) $redemption->invoice_id, (int) $redemption->coupon_id, (int) $redemption->currency_id,
        );
        if ((clone $benefiting)->where(fn (Builder $query) => $query->whereNotNull('paid_at')->orWhereIn('payment_status', [
            PaymentStatusCode::PAID->value, PaymentStatusCode::PARTIAL_REFUND->value, PaymentStatusCode::REFUNDED->value,
        ]))->exists()) {
            $this->confirm($redemption);

            return;
        }

        // An unrelated seller's payment spends no use. Wait for a known
        // terminal invoice and a complete set of cancelled beneficiaries.
        if ($terminal && (clone $benefiting)->exists()
            && ! $benefiting->where('status', '!=', OrderStatusCode::CANCELLED->value)->exists()) {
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
            $coupon = $this->couponRepository->tenantQuery($context->tenantId)
                ->where('code', $code)->lockForUpdate()->first();

            if ($coupon !== null && $orderId !== null) {
                $existing = $this->redemptionRepository->findForOrder($context->tenantId, (int) $coupon->id, $orderId);
                if ($existing !== null) {
                    return $this->storedResult($existing);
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
            $coupon = $this->couponRepository->tenantQuery($tenantId)->whereKey($couponId)->lockForUpdate()->first();
            if ($coupon === null) {
                return null;
            }

            if ($orderId !== null) {
                $existing = $this->redemptionRepository->findForOrder($tenantId, $couponId, $orderId);
                if ($existing !== null) {
                    return $existing->status === CouponRedemptionStatus::RELEASED->value ? null : $existing;
                }
            }

            if (! $this->couponRepository->claimUsageSlot($tenantId, $couponId)) {
                return null;
            }

            return CouponRedemption::create([
                'coupon_id' => $couponId,
                'tenant_id' => $tenantId,
                'user_id' => $userId,
                'order_id' => $orderId,
                'coupon_code' => $coupon->code,
                'discount_amount' => $discountAmount,
                'first_order_only' => $orderId !== null && $coupon->first_order_only,
                'status' => CouponRedemptionStatus::PENDING->value,
            ]);
        });
    }

    public function confirm(CouponRedemption $redemption): CouponRedemption
    {
        CouponRedemption::query()->where('tenant_id', $redemption->tenant_id)->whereKey($redemption->id)
            ->where('status', CouponRedemptionStatus::PENDING->value)
            ->update(['status' => CouponRedemptionStatus::CONFIRMED->value, 'confirmed_at' => now()]);

        return $redemption->refresh();
    }

    public function release(CouponRedemption $redemption): CouponRedemption
    {
        return DB::transaction(function () use ($redemption): CouponRedemption {
            $tenantId = (int) $redemption->tenant_id;
            $couponId = (int) $redemption->coupon_id;
            $this->couponRepository->tenantQuery($tenantId)->whereKey($couponId)->lockForUpdate()->first();

            $changed = CouponRedemption::query()->where('tenant_id', $tenantId)->whereKey($redemption->id)
                ->where('status', CouponRedemptionStatus::PENDING->value)
                ->update(['status' => CouponRedemptionStatus::RELEASED->value, 'released_at' => now()]);
            if ($changed > 0) {
                $this->couponRepository->releaseUsageSlot($tenantId, $couponId);
            }

            return $redemption->refresh();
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
