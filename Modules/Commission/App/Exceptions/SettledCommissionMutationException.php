<?php

declare(strict_types=1);

namespace Modules\Commission\App\Exceptions;

use Modules\Commission\App\Models\OrderItemCommission;

class SettledCommissionMutationException extends CommissionConfigurationException
{
    public function __construct(public readonly OrderItemCommission $commission)
    {
        parent::__construct(
            __('commission::app.errors.settled-immutable')
            .' [commission_id='.$commission->id.']'
        );
    }

    protected function statusCode(): int
    {
        return 409;
    }

    protected function errorKey(): string
    {
        return 'commission';
    }
}
