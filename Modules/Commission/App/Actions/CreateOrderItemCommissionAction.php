<?php

declare(strict_types=1);

namespace Modules\Commission\App\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Commission\App\Builders\CommissionBaseBuilder;
use Modules\Commission\App\Calculators\CommissionCalculator;
use Modules\Commission\App\Enums\CommissionRuleType;
use Modules\Commission\App\Enums\CommissionStatus;
use Modules\Commission\App\Events\OrderItemCommissionCreated;
use Modules\Commission\App\Jobs\RefreshCommissionAvailability;
use Modules\Commission\App\Models\OrderItemCommission;
use Modules\Commission\App\Resolvers\CommissionRuleResolver;
use Modules\Order\App\Contracts\PaidOrderItemBasisInterface;
use Modules\Order\App\Models\OrderItem;
use Throwable;

/**
 * Captures a single order-item commission. Idempotent at the database level
 * (UNIQUE tenant_id + order_item_id); a replay returns the existing row.
 *
 * Reverses the failure swallowing that CustomBaseRepository does — this is
 * financial write code, so a thrown exception MUST propagate to roll the
 * caller's transaction back.
 */
final class CreateOrderItemCommissionAction
{
    public function __construct(
        private readonly CommissionRuleResolver $resolver,
        private readonly CommissionBaseBuilder $baseBuilder,
        private readonly CommissionCalculator $calculator,
        private readonly PaidOrderItemBasisInterface $paidBasis,
    ) {}

    public function execute(OrderItem $orderItem): ?OrderItemCommission
    {
        $product = $orderItem->product;
        $order = $orderItem->order;
        $canonical = (int) ($order?->pricing_snapshot_version ?? 1) >= 2;
        $vendor = $orderItem->vendor_id ?? ($canonical ? null : $product?->vendor_id);
        if ($vendor === null) {
            return null;
        }
        $vendorId = (int) $vendor;
        $tenantId = (int) $orderItem->tenant_id;
        $categoryId = $this->categoryIdOf($product);
        $productId = $orderItem->product_id !== null ? (int) $orderItem->product_id : null;

        if ($order === null) {
            Log::warning('Commission capture skipped — missing order.', [
                'order_item_id' => $orderItem->id,
            ]);

            return null;
        }

        // Verify item↔order↔tenant and vendor↔tenant consistency.
        if ((int) $order->tenant_id !== $tenantId) {
            Log::warning('Commission capture rejected — order/item tenant mismatch.', [
                'order_item_id' => $orderItem->id,
                'item_tenant' => $tenantId,
                'order_tenant' => $order->tenant_id,
            ]);

            return null;
        }

        $currencyId = (int) $order->currency_id;

        return DB::transaction(function () use ($orderItem, $vendorId, $tenantId, $currencyId, $productId, $categoryId, $canonical): ?OrderItemCommission {
            // Double-check under the write lock — concurrent replay safety.
            $existing = OrderItemCommission::where('tenant_id', $tenantId)
                ->where('order_item_id', $orderItem->id)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            try {
                $rate = $this->resolver->resolve($tenantId, $vendorId, $productId, $categoryId);
            } catch (Throwable $e) {
                Log::warning('Commission capture skipped — rate resolution failed.', [
                    'order_item_id' => $orderItem->id,
                    'reason' => $e->getMessage(),
                ]);

                return null;
            }

            $components = null;
            $paidGross = null;
            if ($canonical) {
                $basis = $this->paidBasis->forOrder($tenantId, (int) $orderItem->order_id);
                $paid = collect($basis->items)->first(fn ($row) => $row->orderItemId === (int) $orderItem->id);
                if ($paid === null || ! $basis->hasExactPaidAmounts()) {
                    throw new \DomainException('Canonical commission paid item basis is unavailable.');
                }
                $paidGross = $paid->paidGross;
                $fundedGross = bcadd(bcadd($paidGross, $paid->tenantCouponFunding, 2), $paid->tenantPriceListFunding, 2);
                // Use the exact line tax once. Refunds retain the customer's
                // actually paid gross as the denominator for reversing the fee.
                $base = $this->baseBuilder->build($fundedGross, $paid->taxAmount, 1, tenantId: $tenantId);
                $components = ['pricing_snapshot_version' => $basis->schemaVersion, 'original_line_gross' => $paid->lineGross,
                    'coupon_discount' => $paid->couponDiscount, 'loyalty_discount' => $paid->loyaltyDiscount,
                    'paid_gross' => $paidGross, 'original_line_tax' => $paid->taxAmount];
                if ($basis->schemaVersion === 3) {
                    $components['tenant_coupon_funding'] = $paid->tenantCouponFunding;
                    if (bccomp($paid->tenantPriceListFunding, '0', 2) > 0) {
                        $components['tenant_price_list_funding'] = $paid->tenantPriceListFunding;
                    }
                    if (bccomp($paidGross, '0', 2) === 0 && bccomp(bcadd($paid->tenantCouponFunding, $paid->tenantPriceListFunding, 2), '0', 2) > 0) {
                        $components['coupon_funding_review_required'] = true;
                    }
                }
            } else {
                $base = $this->baseBuilder->build((string) $orderItem->line_total, (string) $orderItem->tax_amount, (int) $orderItem->quantity, tenantId: $tenantId);
            }

            $calculated = $this->calculator->calculate($rate, $base, $currencyId);

            // Persist the immutable snapshot.
            $commission = new OrderItemCommission;
            $commission->tenant_id = $tenantId;
            $commission->order_id = (int) $orderItem->order_id;
            $commission->order_item_id = $orderItem->id;
            $commission->vendor_id = $vendorId;
            $commission->gross_amount = $paidGross ?? $base->lineGross;
            $commission->commission_base_amount = $base->base;
            $commission->commission_amount = $calculated->amount;
            $commission->commission_percentage = $rate->type === CommissionRuleType::PERCENTAGE ? $rate->value : null;
            $commission->commission_type = $rate->type->value;
            $commission->commission_value = $rate->value;
            $commission->commission_rule_id = $rate->ruleId;
            $commission->resolution_source = $rate->source->value;
            $commission->resolution_trace = $rate->trace;
            $commission->base_components = $base->toArray() + ($components ?? []);
            $commission->currency_id = $currencyId;
            $commission->status = CommissionStatus::PENDING->value;
            $commission->settled_at = null;
            $commission->save();

            OrderItemCommissionCreated::dispatch(
                $commission->id,
                $tenantId,
                $orderItem->id,
                $vendorId,
                $currencyId,
            );

            // Funding may already have been observed before this snapshot was captured.
            // Broker loss is repaired by the bounded pending scan; it never fabricates funding.
            try {
                RefreshCommissionAvailability::dispatch($tenantId, (int) $orderItem->order_id);
            } catch (Throwable $e) {
                Log::warning('Deferred captured commission availability.', ['commission_id' => $commission->id, 'error_class' => $e::class]);
            }

            return $commission;
        });
    }

    /**
     * Resolve the product's category for category-scoped rules.
     *
     * This previously read `$product->category_id`, a column that does not
     * exist — products associate to categories through the many-to-many
     * `product_category` pivot. Because the read was null-coalesced it failed
     * silently rather than erroring, so `$categoryId` was **always null** and
     * every category-scoped commission rule silently fell through to the
     * vendor/tenant/default rate instead of matching.
     *
     * `CommissionRuleResolver` takes a single category, so we pick one
     * deterministically: the pivot row flagged `is_primary` (which
     * `ProductService::syncCategories()` sets on the first category of the
     * submitted list), falling back to the lowest `category_id` for products
     * imported or seeded without the flag. Same precedence as
     * `CommissionByCategoryQuery`, so the rate a line was charged and the
     * bucket it reports under always agree.
     *
     * Read straight off the pivot rather than through `$product->categories`:
     * one indexed lookup, and it does not depend on the relation having been
     * eager-loaded by the caller.
     */
    private function categoryIdOf($product): ?int
    {
        if ($product === null) {
            return null;
        }

        $productId = $product->getKey();
        if ($productId === null) {
            return null;
        }

        $categoryId = DB::table('product_category')
            ->where('product_id', $productId)
            ->orderByDesc('is_primary')
            ->orderBy('category_id')
            ->value('category_id');

        return $categoryId === null ? null : (int) $categoryId;
    }
}
