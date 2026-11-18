<?php

declare(strict_types=1);

namespace Modules\Order\App\DTOs;

use Carbon\CarbonImmutable;
use Modules\Order\App\Enums\OrderStatusCode;

/** Trusted internal producer input, never constructed from an HTTP request body. */
final readonly class PhysicalFulfillmentData
{
    public array $items;

    public string $itemsHash;

    public function __construct(
        public int $tenantId,
        public int $orderId,
        public ?int $vendorId,
        public OrderStatusCode $target,
        public int $manifestReference,
        public int $manifestRevision,
        public string $proofHash,
        public bool $isTest,
        public ?CarbonImmutable $occurredAt,
        array $items,
    ) {
        if ($tenantId < 1 || $orderId < 1 || ($vendorId !== null && $vendorId < 1)
            || $manifestReference < 1 || $manifestRevision < 1 || ! preg_match('/^[a-f0-9]{64}$/D', $proofHash)
            || ! in_array($target, [OrderStatusCode::PROCESSING, OrderStatusCode::SHIPPED, OrderStatusCode::DELIVERED], true)
            || ($target !== OrderStatusCode::SHIPPED && $occurredAt === null)) {
            throw new \InvalidArgumentException('Invalid physical fulfillment proof.');
        }
        $this->items = self::normalizeItems($items);
        $this->itemsHash = hash('sha256', json_encode($this->items, JSON_THROW_ON_ERROR));
    }

    public static function normalizeItems(array $items): array
    {
        $normalized = [];
        foreach ($items as $item) {
            if (! is_array($item) || ! is_int($item['id'] ?? null) || $item['id'] < 1 || isset($normalized[$item['id']])
                || ! array_key_exists('vendor_id', $item)
                || ($item['vendor_id'] !== null && (! is_int($item['vendor_id']) || $item['vendor_id'] < 1))
                || ! is_int($item['quantity'] ?? null) || $item['quantity'] < 1
                || ! is_int($item['refunded_quantity'] ?? null) || $item['refunded_quantity'] < 0 || $item['refunded_quantity'] > $item['quantity']
                || ($item['required_quantity'] ?? null) !== $item['quantity'] - $item['refunded_quantity']) {
                throw new \InvalidArgumentException('Invalid physical quantity snapshot.');
            }
            $normalized[$item['id']] = array_intersect_key($item, array_flip(['id', 'vendor_id', 'quantity', 'refunded_quantity', 'required_quantity']));
            ksort($normalized[$item['id']]);
        }
        ksort($normalized);
        if ($normalized === [] || array_sum(array_column($normalized, 'required_quantity')) < 1) {
            throw new \InvalidArgumentException('Physical fulfillment requires remaining purchased units.');
        }

        return array_values($normalized);
    }
}
