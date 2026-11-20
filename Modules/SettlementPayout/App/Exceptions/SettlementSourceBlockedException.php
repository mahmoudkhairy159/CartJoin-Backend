<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Exceptions;

use Modules\Commission\App\Exceptions\CommissionSettlementSourceHold;
use Modules\Refund\App\Exceptions\RefundSettlementEvidenceException;

final class SettlementSourceBlockedException extends SettlementPayoutException
{
    protected string $errorCode = 'settlement-payout.finance-exception';

    public function __construct(
        public readonly CommissionSettlementSourceHold|RefundSettlementEvidenceException|SettlementPaymentEvidenceHold $sourceHold,
        public readonly string $from,
        public readonly string $to,
    ) {
        parent::__construct(__('settlementpayout::app.errors.finance-exception'));
    }

    protected function statusCode(): int
    {
        return 409;
    }
}
