<?php

declare(strict_types=1);

namespace Modules\Order\App\Services;

use Illuminate\Contracts\Container\Container;
use Modules\Loyalty\App\Contracts\LoyaltyAllocationInterface;
use Modules\Order\App\Contracts\PaidOrderItemBasisInterface;
use Modules\Order\App\Contracts\PaidOrderItemBasisRepositoryInterface;
use Modules\Order\App\DTOs\PaidOrderBasisData;
use Modules\Order\App\DTOs\PaidOrderItemBasisData;

final class PaidOrderItemBasisService implements PaidOrderItemBasisInterface
{
    public function __construct(private readonly PaidOrderItemBasisRepositoryInterface $purchases, private readonly Container $container) {}

    public function forOrder(int $tenantId, int $orderId): PaidOrderBasisData
    {
        $order = $this->purchases->purchase($tenantId, $orderId);
        $version = (int) ($order->pricing_snapshot_version ?? 1);
        if ($version === 1) {
            // Explicit compatibility contract: legacy consumers treated line_total
            // as tax-inclusive paid money. Never guess/rewrite old snapshot intent.
            return new PaidOrderBasisData(1, $order->items->map(fn ($item) => new PaidOrderItemBasisData(
                (int) $item->id, (int) $item->quantity, (string) $item->line_total, '0.00', '0.00',
                (string) $item->line_total, bcmul((string) $item->tax_amount, (string) $item->quantity, 2),
                bcmul((string) $item->unit_discount, (string) $item->quantity, 2)))->all(), (string) $order->shipping_total, '0.00');
        }
        if (! in_array($version, [2, 3, 4], true)) {
            throw new \DomainException('Unsupported order pricing snapshot version.');
        }
        // BE-2 item 6: v4 = v3's exact per-line allocation with loyalty as a
        // separate tender instead of a folded-in discount_total component.
        $hasExactAllocation = $version >= 3;
        if ($hasExactAllocation && $order->coupon_shipping_discount === null) {
            throw new \DomainException('Frozen checkout shipping allocation is incomplete.');
        }
        $rows = [];
        $coupon = [];
        foreach ($order->items as $item) {
            if ((int) $item->quantity < 1) {
                throw new \DomainException('Invalid purchased quantity.');
            }
            $legacyPrice = $hasExactAllocation ? null : $item->checkout_price_snapshot;
            if ($hasExactAllocation) {
                if ($item->checkout_base_total === null || $item->checkout_line_discount === null
                    || $item->checkout_tax_total === null || $item->coupon_discount === null
                    || $item->tenant_coupon_funding === null) {
                    throw new \DomainException('Frozen checkout line allocation is incomplete.');
                }
                $base = $this->minor((string) $item->checkout_base_total);
                $discount = $this->minor((string) $item->checkout_line_discount);
                $tax = $this->minor((string) $item->checkout_tax_total);
                $couponShare = $this->minor((string) $item->coupon_discount);
                $tenantFunding = $this->minor((string) $item->tenant_coupon_funding);
                if ($couponShare > $base - $discount
                    || $tenantFunding !== ($item->vendor_id === null ? 0 : $couponShare)
                    || $this->minor((string) $item->line_total) !== $base - $discount - $couponShare + $tax) {
                    throw new \DomainException('Frozen coupon line allocation does not reconcile.');
                }
                $coupon[] = $couponShare;
            } else {
                $base = $this->minor($legacyPrice['base'] ?? bcmul((string) $item->unit_price, (string) $item->quantity, 2));
                $discount = $this->minor($legacyPrice['discount'] ?? bcmul((string) $item->unit_discount, (string) $item->quantity, 2));
                $tax = $this->minor($legacyPrice['tax'] ?? bcmul((string) $item->tax_amount, (string) $item->quantity, 2));
                $tenantFunding = 0;
            }
            if ($discount > $base) {
                throw new \DomainException('Line discount exceeds frozen subtotal.');
            }
            $priceListFunding = $this->contractFunding($item);
            $rows[(int) $item->id] = ['quantity' => (int) $item->quantity, 'base' => $base,
                'net' => $base - $discount, 'tax' => $tax, 'discount' => $discount, 'gross' => $base - $discount + $tax,
                'tenant_funding' => $tenantFunding,
                'price_list_funding' => $priceListFunding,
                'legacy_coupon' => isset($legacyPrice['coupon']) ? $this->minor($legacyPrice['coupon']) : null];
        }
        if (array_sum(array_column($rows, 'base')) !== $this->minor((string) $order->subtotal)
            || array_sum(array_column($rows, 'tax')) !== $this->minor((string) $order->tax_total)) {
            throw new \DomainException('Frozen order/item pricing totals do not reconcile.');
        }
        $couponTotal = $this->minor((string) $order->coupon_discount);
        if (! $hasExactAllocation) {
            $legacyCoupon = array_column($rows, 'legacy_coupon');
            $coupon = ! in_array(null, $legacyCoupon, true)
                ? $legacyCoupon
                : $this->allocate($couponTotal, array_column($rows, 'base', null), array_column($rows, 'net', null));
        }
        if (array_sum($coupon) !== $couponTotal) {
            throw new \DomainException('Frozen order coupon total does not reconcile.');
        }
        $ids = array_keys($rows);
        $goods = [];
        foreach (array_values($rows) as $index => $row) {
            $goods[$ids[$index]] = $row['gross'] - $coupon[$index];
        }
        $loyaltyTotal = $this->minor((string) ($order->loyalty_discount_total ?? '0.00'));
        $shipping = $this->minor((string) $order->shipping_total);
        $goodsLoyalty = min(array_sum($goods), $loyaltyTotal);
        $shippingLoyalty = $loyaltyTotal - $goodsLoyalty;
        if ($version >= 4) {
            // v4: loyalty is a TENDER — it is not part of discount_total and
            // it does not reduce grand_total; it reduces payable_total.
            if (array_sum(array_column($rows, 'discount')) + $couponTotal
                !== $this->minor((string) $order->discount_total)) {
                throw new \DomainException('Frozen discount components do not reconcile.');
            }
            if (array_sum($goods) + $shipping !== $this->minor((string) $order->grand_total)
                || array_sum($goods) + $shipping - $loyaltyTotal !== $this->minor((string) $order->payable_total)) {
                throw new \DomainException('Frozen payable total does not reconcile.');
            }
        } else {
            if (array_sum(array_column($rows, 'discount')) + $couponTotal + $loyaltyTotal
                !== $this->minor((string) $order->discount_total)) {
                throw new \DomainException('Frozen discount components do not reconcile.');
            }
            if ($shippingLoyalty > $shipping || array_sum($goods) + $shipping - $loyaltyTotal !== $this->minor((string) $order->grand_total)) {
                throw new \DomainException('Frozen payable total does not reconcile.');
            }
        }
        $loyaltyShares = $this->allocate($goodsLoyalty, array_values($goods), array_values($goods));
        if ($loyaltyTotal > 0 && ! $this->container->bound(LoyaltyAllocationInterface::class)) {
            throw new \DomainException('Loyalty allocation evidence is unavailable.');
        }
        $actual = collect($this->container->bound(LoyaltyAllocationInterface::class)
            ? $this->container->make(LoyaltyAllocationInterface::class)->forOrder($tenantId, $orderId) : [])->keyBy('order_item_id');
        if ($actual->isNotEmpty()) {
            if ($actual->keys()->diff($ids)->isNotEmpty()) {
                throw new \DomainException('Loyalty allocation belongs to another purchase line.');
            }
            $actualTotal = 0;
            foreach ($ids as $index => $id) {
                $value = (int) ($actual->get($id)['value_minor'] ?? 0);
                if ($value < 0 || $value > $goods[$id]) {
                    throw new \DomainException('Loyalty allocation exceeds the paid goods basis; shipping requires review.');
                }
                $loyaltyShares[$index] = $value;
                $actualTotal += $value;
            }
            if ($actualTotal !== $goodsLoyalty) {
                throw new \DomainException('Loyalty goods allocation does not reconcile; shipping requires review.');
            }
        }
        $items = [];
        foreach (array_values($rows) as $index => $row) {
            $items[] = new PaidOrderItemBasisData($ids[$index], $row['quantity'], $this->money($row['gross']),
                $this->money($coupon[$index]), $this->money($loyaltyShares[$index]),
                $this->money($goods[$ids[$index]] - $loyaltyShares[$index]), $this->money($row['tax']), $this->money($row['discount']),
                $this->money($row['tenant_funding']), $this->money($row['price_list_funding']));
        }

        return new PaidOrderBasisData($version, $items, $this->money($shipping - $shippingLoyalty), $this->money($shippingLoyalty));
    }

    private function contractFunding(object $item): int
    {
        $agreement = $item->price_list_snapshot['vendor_agreement'] ?? null;
        if ($agreement === null && $item->tenant_price_list_funding === null) {
            return 0;
        }
        if ($agreement === null || $item->tenant_price_list_funding === null || $item->vendor_id === null
            || (int) $agreement['vendor_id'] !== (int) $item->vendor_id) {
            throw new \DomainException('Frozen contracted funding evidence is incomplete.');
        }
        $amount = $this->minor((string) $item->tenant_price_list_funding);
        if ($amount !== $this->minor($agreement['tenant_funding_per_unit']) * (int) $item->quantity
            || ($amount > 0) !== ((int) $agreement['funding_owner'] === 2)) {
            throw new \DomainException('Frozen contracted funding does not reconcile.');
        }

        return $amount;
    }

    /** Exact cent allocation, capped independently of weight, stable line order. */
    private function allocate(int $total, array $weights, array $caps): array
    {
        if ($total > array_sum($caps)) {
            throw new \DomainException('Discount exceeds its eligible frozen basis.');
        }
        $result = array_fill(0, count($weights), 0);
        $denominator = array_sum($weights);
        foreach ($weights as $index => $weight) {
            $result[$index] = $denominator > 0 ? min($caps[$index], (int) bcdiv(bcmul((string) $total, (string) $weight, 0), (string) $denominator, 0)) : 0;
        }
        $remaining = $total - array_sum($result);
        foreach ($caps as $index => $cap) {
            $add = min($remaining, $cap - $result[$index]);
            $result[$index] += $add;
            $remaining -= $add;
        }

        return $result;
    }

    private function minor(string $amount): int
    {
        if (bccomp($amount, '0.00', 2) < 0) {
            throw new \DomainException('Negative frozen pricing component.');
        }

        return (int) bcmul($amount, '100', 0);
    }

    private function money(int $minor): string
    {
        return bcdiv((string) $minor, '100', 2);
    }
}
