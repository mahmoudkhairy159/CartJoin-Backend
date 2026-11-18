<?php

declare(strict_types=1);

namespace Modules\MarketplaceOps\App\Exceptions;

final class OperationsException extends \RuntimeException
{
    public function __construct(public readonly string $reason, int $status = 409)
    {
        parent::__construct(__('marketplaceops::app.errors.'.$reason), $status);
    }
}
