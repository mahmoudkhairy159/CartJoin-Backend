<?php

declare(strict_types=1);

namespace Modules\Commission\App\Exceptions;

class UnsupportedCurrencyPrecisionException extends CommissionConfigurationException
{
    public function __construct(public readonly int $currencyId)
    {
        parent::__construct(
            __('commission::app.errors.unsupported-currency-precision')
            .' [currency_id='.$currencyId.']'
        );
    }
}
