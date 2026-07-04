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
        public readonly string $methodType,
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
     * Adapt to Cart's ShippingEstimatorInterface shape.
     *
     * @return array{method: string, rate: string, eta: ?string}
     */
    public function toEstimatorArray(): array
    {
        return [
            'method' => $this->methodName,
            'rate' => $this->rate,
            'eta' => $this->eta(),
        ];
    }
}
