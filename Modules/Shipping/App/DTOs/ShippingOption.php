<?php

declare(strict_types=1);

namespace Modules\Shipping\App\DTOs;

/**
 * A resolved shipping option (method + computed rate + ETA). Returned by
 * ShippingCalculatorService and adapted into Cart's ShippingEstimator shape.
 */
final class ShippingOption
{
    public function __construct(
        public readonly int $methodId,
        public readonly string $methodName,
        public readonly int $methodType,
        public readonly string $rate,
        public readonly ?int $estimatedDays = null,
        public readonly ?string $carrier = null,
    ) {}

    /**
     * Human-readable ETA (e.g. "3 days"), or null when no estimate.
     */
    public function eta(): ?string
    {
        if ($this->estimatedDays === null) {
            return null;
        }

        if ($this->estimatedDays <= 1) {
            return $this->estimatedDays.' day';
        }

        return $this->estimatedDays.' days';
    }

    /**
     * Adapt to Cart's ShippingEstimatorInterface shape — the storefront
     * contract: `id` for the checkout payload's shipping_method_id, `name`/
     * `description` for the radio list, `cost` for totals, `eta_*_days` for
     * the day estimate.
     *
     * @return array{id: int, name: string, description: ?string, cost: string, eta_min_days: ?int, eta_max_days: ?int}
     */
    public function toEstimatorArray(): array
    {
        return [
            'id' => $this->methodId,
            'name' => $this->methodName,
            'description' => $this->carrier,
            'cost' => $this->rate,
            'eta_min_days' => $this->estimatedDays,
            'eta_max_days' => $this->estimatedDays,
        ];
    }
}
