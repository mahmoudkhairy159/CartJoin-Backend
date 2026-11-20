<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Exceptions;

final class SettlementPaymentEvidenceHold extends \DomainException
{
    public readonly ?int $orderItemId;

    public function __construct(public readonly string $reason, public readonly int $sourceId, public readonly int $orderId)
    {
        $this->orderItemId = null;
        parent::__construct(__('settlementpayout::app.exceptions.reason.'.str_replace('_', '-', $reason)));
    }
}
