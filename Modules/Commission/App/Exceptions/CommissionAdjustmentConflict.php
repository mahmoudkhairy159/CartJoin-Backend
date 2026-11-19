<?php

declare(strict_types=1);

namespace Modules\Commission\App\Exceptions;

final class CommissionAdjustmentConflict extends CommissionConfigurationException
{
    public function __construct()
    {
        parent::__construct(__('commission::app.adjustments.request-conflict'));
    }

    protected function statusCode(): int
    {
        return 409;
    }

    protected function errorKey(): string
    {
        return 'idempotency_key';
    }
}
