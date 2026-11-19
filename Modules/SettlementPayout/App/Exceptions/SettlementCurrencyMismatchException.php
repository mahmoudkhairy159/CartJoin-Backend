<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Exceptions;

class SettlementCurrencyMismatchException extends SettlementPayoutException
{
    protected string $errorCode = 'settlement.currency-mismatch';

    public function __construct()
    {
        parent::__construct(__('settlementpayout::app.errors.currency-mismatch'));
    }
}
