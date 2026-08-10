<?php

declare(strict_types=1);

namespace App\Exceptions\Tenancy;

use LogicException;

final class TenantContextMissing extends LogicException
{
    public function __construct(string $operation)
    {
        parent::__construct("Tenant context is required for {$operation}.");
    }
}
