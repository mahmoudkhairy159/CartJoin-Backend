<?php

declare(strict_types=1);

namespace Modules\Commission\App\Exceptions;

use DomainException;

final class CommissionSettlementSourceHold extends DomainException
{
    private function __construct(
        public readonly string $reason,
        public readonly int $sourceId,
        public readonly ?int $orderId,
        public readonly ?int $orderItemId,
        string $message,
    ) {
        parent::__construct($message);
    }

    public static function fundedCapture(int $sourceId, int $orderId, int $orderItemId): self
    {
        return new self('funded_capture', $sourceId, $orderId, $orderItemId, 'A funded commission capture is unresolved.');
    }

    public static function unprovenOwnership(int $sourceId, int $orderId, int $orderItemId): self
    {
        return new self('unproven_refund_ownership', $sourceId, $orderId, $orderItemId, 'Succeeded original refund has no proven frozen vendor ownership; review is required.');
    }

    public static function unprovenReversal(int $sourceId, ?int $orderId, ?int $orderItemId): self
    {
        return new self('unproven_fee_reversal', $sourceId, $orderId, $orderItemId, 'Automatic fee reversal lacks original succeeded refund proof.');
    }
}
