<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Exceptions;

final class UnresolvedCommissionCaptureException extends SettlementPayoutException
{
    protected string $errorCode = 'settlement-payout.unresolved-commission-capture';

    public function __construct(public readonly ?SettlementSourceBlockedException $blocked = null)
    {
        parent::__construct(__('settlementpayout::app.errors.unresolved-commission-capture'));
    }

    protected function statusCode(): int
    {
        return 409;
    }
}
