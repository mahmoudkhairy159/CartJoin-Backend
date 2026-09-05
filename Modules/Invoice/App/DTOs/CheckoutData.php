<?php

declare(strict_types=1);

namespace Modules\Invoice\App\DTOs;

final readonly class CheckoutData
{
    public function __construct(
        public ?int $shippingMethodId,
        public array $shippingAddress,
        public ?array $billingAddress,
    ) {}

    /**
     * Create from raw checkout request data.
     */
    public static function fromArray(array $data): self
    {
        return new self(
            shippingMethodId: isset($data['shipping_method_id']) ? (int) $data['shipping_method_id'] : null,
            shippingAddress: $data['shipping_address'] ?? [],
            billingAddress: $data['billing_address'] ?? null,
        );
    }

    /**
     * Convert to array for serialization or logging.
     *
     * @return array{shipping_method_id: int|null, shipping_address: array, billing_address: array|null}
     */
    public function toArray(): array
    {
        return [
            'shipping_method_id' => $this->shippingMethodId,
            'shipping_address' => $this->shippingAddress,
            'billing_address' => $this->billingAddress,
        ];
    }
}
