<?php

declare(strict_types=1);

namespace Modules\Refund\App\Exceptions;

use DomainException;

final class RefundSettlementEvidenceException extends DomainException
{
    private function __construct(
        public readonly string $reason,
        public readonly int $sourceId,
        public readonly int $orderId,
        public readonly int $orderItemId,
        string $message,
    ) {
        parent::__construct($message);
    }

    public static function unprovenTime(object $row): self
    {
        return new self('unproven_refund_timing', (int) $row->id, (int) $row->order_id, (int) $row->order_item_id, 'Original succeeded refund timing is unproven.');
    }

    public static function invalidGross(object $row): self
    {
        return new self('invalid_refund_line', (int) $row->id, (int) $row->order_id, (int) $row->order_item_id, 'A settled refund line must have positive gross.');
    }
}
