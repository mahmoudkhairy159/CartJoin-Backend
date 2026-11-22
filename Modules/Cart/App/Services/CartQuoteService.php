<?php

declare(strict_types=1);

namespace Modules\Cart\App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Cart\App\Contracts\CartQuoteInterface;
use Modules\Cart\App\DTOs\CartQuote;
use Modules\Cart\App\Models\Cart;
use Modules\Cart\App\Repositories\CartRepository;
use Modules\Coupon\App\Contracts\CouponPriceResolverInterface;
use Modules\Coupon\App\DTOs\CouponCartContext;
use Modules\Coupon\App\DTOs\CouponDiscountResult;
use Modules\Coupon\App\Enums\CouponRejectionReason;
use Modules\Currency\App\Support\CatalogCurrency;
use Modules\Pricing\App\Contracts\PriceResolverInterface;
use Modules\Pricing\App\DTOs\Money;
use Modules\Pricing\App\DTOs\PriceContext;
use Modules\Pricing\App\Services\Stages\TaxStage;

final class CartQuoteService implements CartQuoteInterface
{
    public function __construct(
        private readonly CartRepository $carts,
        private readonly PriceResolverInterface $pricing,
        private readonly TaxStage $tax,
    ) {}

    public function previewCoupon(int $tenantId, int $userId, string $code): CouponDiscountResult
    {
        $cart = $this->carts->findActiveForBuyer($tenantId, $userId);
        $prices = $cart === null ? [] : $this->priceLines($cart);
        $cart ??= new Cart(['tenant_id' => $tenantId, 'user_id' => $userId]);

        return $this->quote($cart, $prices, code: $code)->coupon
            ?? CouponDiscountResult::rejected(CouponRejectionReason::NOT_FOUND);
    }

    public function priceLines(Cart $cart, ?Collection $items = null): array
    {
        $items ??= $cart->items()->with('variant.product')->orderBy('id')->get();
        $cart->loadMissing(['currency', 'user']);
        $currency = $cart->currency?->code ?? (string) config('cart.default_currency', 'USD');
        $catalogCurrency = $cart->currency !== null && $currency !== (string) config('cart.default_currency', 'USD')
            ? CatalogCurrency::payable($cart->currency) : null;
        $guestBuyer = (bool) ($cart->user?->is_guest ?? true);
        $now = now();
        $prices = [];
        foreach ($items as $item) {
            $vendorId = $item->variant?->product?->vendor_id;
            $context = new PriceContext(
                tenantId: (int) $cart->tenant_id,
                userId: $guestBuyer ? null : (int) $cart->user_id,
                vendorId: $vendorId === null ? null : (int) $vendorId,
                quantity: max(1, (int) $item->quantity),
                currency: $currency,
                evaluatedAt: $now,
                channel: 'web',
                guestBuyer: $guestBuyer,
                catalogCurrency: $catalogCurrency?->code === $currency ? $catalogCurrency : null,
            );
            $prices[(int) $item->id] = [
                'variant_id' => (int) $item->variant_id,
                'product_id' => (int) ($item->variant?->product_id ?? 0),
                'vendor_id' => $vendorId,
                'context' => $context,
                'quote' => $this->pricing->forCart($context, (int) $item->variant_id),
            ];
        }
        ksort($prices);

        return $prices;
    }

    public function quote(Cart $cart, array $prices, ?string $shipping = null, ?string $code = null): CartQuote
    {
        $shipping = $shipping === null ? null : bcadd($shipping, '0', 2);
        $attached = $code === null;
        $code = strtoupper(trim((string) ($code ?? $cart->coupon_code)));
        $shippingShares = $this->allocate($shipping ?? '0.00', array_map(fn (array $line) => $line['quote']->base->amount, $prices));
        $coupon = $code === '' ? null : $this->coupon($cart, $code, $prices, $shippingShares, $shipping === null);
        if ($attached && $coupon?->eligible && $cart->coupon_id !== null && (int) $cart->coupon_id !== $coupon->couponId) {
            $coupon = CouponDiscountResult::rejected(CouponRejectionReason::NOT_FOUND);
        }
        $eligible = $coupon?->eligible ? ($coupon->eligibleLineIds ?? array_keys($prices)) : [];
        $eligibleIds = array_fill_keys($eligible, true);
        $eligibleAmounts = [];
        foreach ($eligible as $id) {
            $lineQuote = $prices[$id]['quote'];
            $eligibleAmounts[$id] = $lineQuote->contractedDiscountLimit() ?? $lineQuote->gross->amount;
        }
        $couponShares = $this->allocate($coupon?->discountAmount ?? '0.00', $eligibleAmounts);
        $discountsShipping = bccomp($coupon?->shippingDiscountAmount ?? '0.00', '0.00', 2) > 0;

        $totals = array_fill_keys([
            'subtotal', 'line_discount_total', 'coupon_discount', 'coupon_shipping_discount',
            'discount_total', 'tax_total', 'shipping_total', 'grand_total', 'loyalty_adjustment',
        ], '0.00');
        $lines = [];
        $priceListSnapshots = [];
        foreach ($prices as $id => $price) {
            $lineQuote = $price['quote'];
            if (($snapshot = $lineQuote->priceListSnapshot()) !== null) {
                $priceListSnapshots[$id] = $snapshot;
            }
            $couponShare = $couponShares[$id] ?? '0.00';
            if (bccomp($couponShare, '0.00', 2) > 0) {
                $lineQuote = ($this->tax)($lineQuote->withAmounts(
                    gross: $lineQuote->gross->sub(new Money($couponShare, $lineQuote->currency)),
                ), $price['context']);
            }
            $tax = $lineQuote->tax->amount;
            // Included tax is removed from the original base here and added
            // back exactly once when computing the final payable.
            $subtotal = $lineQuote->taxMode === 'inclusive'
                ? bcsub($lineQuote->base->amount, $tax, 2)
                : $lineQuote->base->amount;
            $shippingShare = $shippingShares[$id] ?? '0.00';
            $shippingDiscount = $discountsShipping && isset($eligibleIds[$id]) ? $shippingShare : '0.00';
            $line = [
                'subtotal' => $subtotal,
                'line_discount_total' => $lineQuote->discount->amount,
                'coupon_discount' => $couponShare,
                'coupon_shipping_discount' => $shippingDiscount,
                'discount_total' => bcadd($lineQuote->discount->amount, $couponShare, 2),
                'tax_total' => $tax,
                'shipping_total' => bcsub($shippingShare, $shippingDiscount, 2),
                'grand_total' => bcadd($lineQuote->subtotal->amount, bcsub($shippingShare, $shippingDiscount, 2), 2),
            ];
            foreach ($line as $key => $amount) {
                $totals[$key] = bcadd($totals[$key], $amount, 2);
            }
            $lines[$id] = [
                ...$line,
                'variant_id' => $price['variant_id'],
                'vendor_id' => $price['vendor_id'],
                'unit_price' => bcdiv($lineQuote->base->amount, (string) $price['context']->quantity, 2),
                'unit_discount' => bcdiv($lineQuote->discount->amount, (string) $price['context']->quantity, 2),
                'unit_tax' => bcdiv($tax, (string) $price['context']->quantity, 2),
                'paid_goods' => $lineQuote->subtotal->amount,
                'flash_sale_product_id' => $lineQuote->source['flash_sale']['flash_sale_product_id'] ?? null,
                'flash_sale' => $lineQuote->source['flash_sale']['offer'] ?? null,
                'flash_discount' => $lineQuote->source['flash_sale']['discount_amount'] ?? '0.00',
                'flash_sale_base_price' => $lineQuote->source['flash_sale']['base_currency_sale_price'] ?? null,
                'quantity' => $price['context']->quantity,
            ];
        }

        $agreements = array_filter($priceListSnapshots, static fn (array $snapshot): bool => isset($snapshot['vendor_agreement']));
        $revision = hash('sha256', json_encode([
            $cart->id, $cart->currency_id, $shipping, $code, $coupon?->couponId, $coupon?->reasonCode(),
            array_map(static fn (array $line): array => array_diff_key($line, ['flash_sale' => true]), $lines),
            ...($agreements === [] ? [] : [array_map(static fn (array $snapshot): int => (int) $snapshot['vendor_agreement']['proposal_id'], $agreements)]),
        ], JSON_THROW_ON_ERROR));

        return new CartQuote($lines, $totals, $coupon, $revision, $priceListSnapshots);
    }

    private function coupon(Cart $cart, string $code, array $prices, array $shippingShares, bool $awaitingShipping): CouponDiscountResult
    {
        if ($cart->user?->is_guest || ! app()->bound(CouponPriceResolverInterface::class)) {
            return CouponDiscountResult::rejected(CouponRejectionReason::NOT_FOUND);
        }

        $productIds = array_unique(array_column($prices, 'product_id'));
        $categories = DB::table('product_category as pc')
            ->join('products as p', 'p.id', '=', 'pc.product_id')
            ->where('p.tenant_id', $cart->tenant_id)
            ->whereIn('pc.product_id', $productIds)
            ->get(['pc.product_id', 'pc.category_id'])
            ->groupBy('product_id');

        $lines = [];
        $hasDiscount = false;
        $suppressed = false;
        foreach ($prices as $id => $line) {
            $quote = $line['quote'];
            $hasDiscount = $hasDiscount || ! $quote->discount->isZero();
            $suppressed = $suppressed || (bool) ($quote->source['promotion']['suppresses_coupon'] ?? false);
            if ($line['product_id'] === 0 || ($quote->source['resolved'] ?? true) === false) {
                continue;
            }
            $lines[$id] = [
                'product_id' => $line['product_id'],
                'category_ids' => $categories->get($line['product_id'], collect())->pluck('category_id')->map(fn ($id) => (int) $id)->all(),
                'amount' => $quote->gross->amount,
                'shipping' => $shippingShares[$id] ?? '0.00',
                'allows_merchandise_discount' => ($quote->source['flash_sale']['allows_stacking'] ?? true)
                    && $quote->contractedDiscountLimit() !== '0.00',
                'merchandise_discount_cap' => $quote->contractedDiscountLimit(),
            ];
        }

        return app(CouponPriceResolverInterface::class)->resolveForCart($code, new CouponCartContext(
            tenantId: (int) $cart->tenant_id,
            userId: (int) $cart->user_id,
            subtotal: '0.00',
            hasExistingDiscount: $hasDiscount,
            currencyId: $cart->currency_id === null ? null : (int) $cart->currency_id,
            lines: $lines,
            awaitingShipping: $awaitingShipping,
            promotionSuppressesCoupon: $suppressed,
        ));
    }

    /**
     * Cumulative shares distribute whole cents without exceeding eligible
     * line value when the total is capped at the sum of the line weights.
     */
    private function allocate(string $total, array $weights): array
    {
        if ($weights === [] || bccomp($total, '0.00', 2) === 0) {
            return [];
        }
        $sum = array_reduce($weights, fn (string $sum, string $weight) => bcadd($sum, $weight, 2), '0.00');
        if ($sum === '0.00') {
            $weights = array_fill_keys(array_keys($weights), '1.00');
            $sum = (string) count($weights);
        }
        $running = $previous = '0.00';
        $shares = [];
        foreach ($weights as $key => $weight) {
            $running = bcadd($running, $weight, 2);
            $throughLine = bcdiv(bcmul($total, $running, 4), $sum, 2);
            $shares[$key] = bcsub($throughLine, $previous, 2);
            $previous = $throughLine;
        }

        return $shares;
    }
}
