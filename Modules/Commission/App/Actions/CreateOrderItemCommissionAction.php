<?php

declare(strict_types=1);

namespace Modules\Commission\App\Actions;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Commission\App\Builders\CommissionBaseBuilder;
use Modules\Commission\App\Calculators\CommissionCalculator;
use Modules\Commission\App\DTOs\ResolvedRate;
use Modules\Commission\App\Enums\CommissionRuleType;
use Modules\Commission\App\Enums\CommissionStatus;
use Modules\Commission\App\Events\OrderItemCommissionCreated;
use Modules\Commission\App\Exceptions\CommissionConfigurationException;
use Modules\Commission\App\Jobs\RefreshCommissionAvailability;
use Modules\Commission\App\Models\OrderItemCommission;
use Modules\Commission\App\Repositories\OrderItemCommissionRepository;
use Modules\Commission\App\Resolvers\CommissionRuleResolver;
use Modules\Order\App\Contracts\PaidOrderItemBasisInterface;
use Modules\Order\App\DTOs\PaidOrderBasisData;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Throwable;

/**
 * Captures a single order-item commission. Idempotent at the database level
 * (UNIQUE tenant_id + order_item_id); a replay returns the existing row.
 *
 * Recoverable financial data problems leave a per-item retry record. A
 * database error propagates so confirmation cannot commit without evidence.
 */
final class CreateOrderItemCommissionAction
{
    public function __construct(
        private readonly CommissionRuleResolver $resolver,
        private readonly CommissionBaseBuilder $baseBuilder,
        private readonly CommissionCalculator $calculator,
        private readonly PaidOrderItemBasisInterface $paidBasis,
        private readonly OrderItemCommissionRepository $commissions,
    ) {}

    public function execute(OrderItem $orderItem): ?OrderItemCommission
    {
        return $this->capture(
            $orderItem,
            fn () => $this->paidBasis->forOrder((int) $orderItem->tenant_id, (int) $orderItem->order_id),
            fn () => $this->confirmedAt($orderItem->order),
        );
    }

    /** @return list<OrderItemCommission> */
    public function executeForOrder(Order $order): array
    {
        $order->loadMissing('items.product');
        $basis = null;
        $loadPaidBasis = function () use ($order, &$basis): PaidOrderBasisData {
            return $basis ??= $this->paidBasis->forOrder((int) $order->tenant_id, (int) $order->id);
        };
        $confirmedAt = false;
        $loadConfirmedAt = function () use ($order, &$confirmedAt): ?DateTimeInterface {
            if ($confirmedAt === false) {
                $confirmedAt = $this->confirmedAt($order);
            }

            return $confirmedAt;
        };
        $captured = [];
        foreach ($order->items as $item) {
            $item->setRelation('order', $order);
            $commission = $this->capture($item, $loadPaidBasis, $loadConfirmedAt);
            if ($commission !== null) {
                $captured[] = $commission;
            }
        }

        return $captured;
    }

    /**
     * @param  callable(): PaidOrderBasisData  $loadPaidBasis
     * @param  callable(): ?DateTimeInterface  $loadConfirmedAt
     */
    private function capture(
        OrderItem $orderItem,
        callable $loadPaidBasis,
        callable $loadConfirmedAt,
    ): ?OrderItemCommission {
        $order = $orderItem->order;
        $tenantId = (int) $orderItem->tenant_id;
        if ($order === null || (int) $order->tenant_id !== $tenantId || $order->isReplacement()) {
            return null;
        }
        $canonical = (int) ($order->pricing_snapshot_version ?? 1) >= 2;
        if ($canonical && $orderItem->vendor_id === null) {
            return null;
        }

        return DB::transaction(function () use ($orderItem, $order, $tenantId, $canonical, $loadPaidBasis, $loadConfirmedAt): ?OrderItemCommission {
            // Lock an existing row even when the commission has never been written.
            if (! $this->commissions->lockItemForCapture($orderItem)) {
                return null;
            }
            $failure = $this->commissions->captureFailure($orderItem);
            $existing = OrderItemCommission::where('tenant_id', $tenantId)->where('order_item_id', $orderItem->id)->lockForUpdate()->first();
            if ($existing !== null) {
                if ($failure !== null) {
                    $this->commissions->clearCaptureFailure($orderItem);
                }

                return $existing;
            }

            $product = $orderItem->product;
            if ($product !== null && (int) $product->tenant_id !== $tenantId) {
                $product = null;
            }
            $vendor = $failure->vendor_id ?? $orderItem->vendor_id ?? $product?->vendor_id;
            if ($vendor === null) {
                return null;
            }
            $vendorId = (int) $vendor;
            $category = $failure === null ? $this->categoryIdOf($product) : $failure->category_id;
            $categoryId = $category === null ? null : (int) $category;
            $productId = $orderItem->product_id === null ? null : (int) $orderItem->product_id;
            $currencyId = (int) $order->currency_id;
            $rate = null;

            try {
                if (($failure->resolved_rate ?? null) !== null) {
                    $rate = ResolvedRate::fromArray(json_decode($failure->resolved_rate, true, 512, JSON_THROW_ON_ERROR));
                } else {
                    $asOf = $loadConfirmedAt();
                    if ($asOf === null && isset($failure->created_at)) {
                        $asOf = CarbonImmutable::parse($failure->created_at, 'UTC');
                    }
                    $rate = $this->resolver->resolve($tenantId, $vendorId, $productId, $categoryId, $currencyId, $asOf);
                }
                [$base, $paidGross, $components] = $this->buildBase($orderItem, $canonical, $loadPaidBasis);
                $calculated = $this->calculator->calculate($rate, $base, $currencyId);
            } catch (DomainException|CommissionConfigurationException $error) {
                $this->commissions->recordCaptureFailure($orderItem, $vendorId, $categoryId, $rate, $error);
                if ($failure === null || $failure->failure_class !== $error::class) {
                    Log::warning('Commission capture awaits repair.', [
                        'tenant_id' => $tenantId,
                        'order_id' => $orderItem->order_id,
                        'order_item_id' => $orderItem->id,
                        'failure_class' => $error::class,
                    ]);
                }

                return null;
            }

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
            $commission->resolution_trace = [...$rate->trace, ['tier' => 'rate_snapshot', 'snapshot' => $rate->terms()]];
            $commission->base_components = $base->toArray() + $components + ['category_id' => $categoryId];
            $commission->currency_id = $currencyId;
            $commission->status = CommissionStatus::PENDING->value;
            $commission->settled_at = null;
            $commission->save();
            if ($failure !== null) {
                $this->commissions->clearCaptureFailure($orderItem);
            }

            OrderItemCommissionCreated::dispatch(
                $commission->id,
                $tenantId,
                $orderItem->id,
                $vendorId,
                $currencyId,
            );

            // Funding may already have been observed before this snapshot was captured.
            // Broker loss is repaired by the bounded pending scan; it never fabricates funding.
            DB::afterCommit(static function () use ($tenantId, $orderItem, $commission): void {
                try {
                    RefreshCommissionAvailability::dispatch($tenantId, (int) $orderItem->order_id);
                } catch (Throwable $e) {
                    Log::warning('Deferred captured commission availability.', ['commission_id' => $commission->id, 'error_class' => $e::class]);
                }
            });

            return $commission;
        });
    }

    private function confirmedAt(Order $order): ?DateTimeInterface
    {
        return $order->statusHistory()
            ->where('tenant_id', $order->tenant_id)
            ->where('to_status', OrderStatus::CONFIRMED->value)
            ->oldest('id')
            ->value('created_at');
    }

    /** @param callable(): PaidOrderBasisData $loadPaidBasis */
    private function buildBase(OrderItem $orderItem, bool $canonical, callable $loadPaidBasis): array
    {
        $tenantId = (int) $orderItem->tenant_id;
        if (! $canonical) {
            return [$this->baseBuilder->build((string) $orderItem->line_total, (string) $orderItem->tax_amount, (int) $orderItem->quantity, tenantId: $tenantId), null, []];
        }

        $basis = $loadPaidBasis();
        $paid = collect($basis->items)->first(fn ($row) => $row->orderItemId === (int) $orderItem->id);
        if ($paid === null || ! $basis->hasExactPaidAmounts()) {
            throw new DomainException('Canonical commission paid item basis is unavailable.');
        }
        $paidGross = $paid->paidGross;
        $tenantFunding = bcadd($paid->tenantCouponFunding, $paid->tenantPriceListFunding, 2);
        $fundedGross = bcadd($paidGross, $tenantFunding, 2);
        // Use the exact line tax once. Refunds use the buyer-paid gross.
        $base = $this->baseBuilder->build($fundedGross, $paid->taxAmount, 1, tenantId: $tenantId);
        $components = ['pricing_snapshot_version' => $basis->schemaVersion, 'original_line_gross' => $paid->lineGross,
            'coupon_discount' => $paid->couponDiscount, 'loyalty_discount' => $paid->loyaltyDiscount,
            'paid_gross' => $paidGross, 'original_line_tax' => $paid->taxAmount];
        if ($basis->schemaVersion === 3) {
            $components['tenant_coupon_funding'] = $paid->tenantCouponFunding;
            if (bccomp($paid->tenantPriceListFunding, '0', 2) > 0) {
                $components['tenant_price_list_funding'] = $paid->tenantPriceListFunding;
            }
            if (bccomp($paidGross, '0', 2) === 0 && bccomp($tenantFunding, '0', 2) > 0) {
                $components['coupon_funding_review_required'] = true;
            }
        }

        return [$base, $paidGross, $components];
    }

    /** Prefer the primary category, then the lowest ID for imported products without one. */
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
