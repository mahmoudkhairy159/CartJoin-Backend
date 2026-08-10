<?php

declare(strict_types=1);

namespace App\Exceptions\Tenancy;

use RuntimeException;

final class TenantNotResolvable extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Tenant context could not be resolved.');
    }
}
