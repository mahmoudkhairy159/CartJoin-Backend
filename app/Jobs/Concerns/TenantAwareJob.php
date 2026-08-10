<?php

declare(strict_types=1);

namespace App\Jobs\Concerns;

use App\Jobs\Middleware\InitializeTenancyForJob;

trait TenantAwareJob
{
    /** @return array<int, InitializeTenancyForJob> */
    public function middleware(): array
    {
        return [new InitializeTenancyForJob((int) $this->tenantId)];
    }
}
