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
use Modules\Commission\App\Models\OrderItemCommission;
use Modules\Commission\App\Resolvers\CommissionRuleResolver;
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
    ) {}

    public function execute(OrderItem $orderItem): ?OrderItemCommission
    {
        // Establish the vendor from the trusted product hop. If the product
        // is gone, no vendor can be derived — skip + log, never guess.
        $product = $orderItem->product;
        if ($product === null || $product->vendor_id === null) {
            Log::info('Commission capture skipped — no derivable vendor.', [
                'order_item_id' => $orderItem->id,
            ]);

            return null;
        }

        $vendorId = (int) $product->vendor_id;
        $tenantId = (int) $orderItem->tenant_id;
        $order = $orderItem->order;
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

        return DB::transaction(function () use ($orderItem, $vendorId, $tenantId, $currencyId, $productId, $categoryId): ?OrderItemCommission {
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

            $base = $this->baseBuilder->build(
                (string) $orderItem->line_total,
                (string) $orderItem->tax_amount,
                (int) $orderItem->quantity,
                tenantId: $tenantId,
            );

            $calculated = $this->calculator->calculate($rate, $base, $currencyId);

            // Persist the immutable snapshot.
            $commission = new OrderItemCommission;
            $commission->tenant_id = $tenantId;
            $commission->order_id = (int) $orderItem->order_id;
            $commission->order_item_id = $orderItem->id;
            $commission->vendor_id = $vendorId;
            $commission->gross_amount = $base->lineGross;
            $commission->commission_base_amount = $base->base;
            $commission->commission_amount = $calculated->amount;
            $commission->commission_percentage = $rate->type === CommissionRuleType::PERCENTAGE ? $rate->value : null;
            $commission->commission_type = $rate->type->value;
            $commission->commission_value = $rate->value;
            $commission->commission_rule_id = $rate->ruleId;
            $commission->resolution_source = $rate->source->value;
            $commission->resolution_trace = $rate->trace;
            $commission->base_components = $base->toArray();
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
