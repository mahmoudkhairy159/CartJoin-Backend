<?php

declare(strict_types=1);

namespace App\Jobs\Concerns;

use App\Jobs\Middleware\InitializeTenancyForJob;
use Illuminate\Queue\InteractsWithQueue;

trait TenantAwareJob
{
    use InteractsWithQueue;

    /** @return array<int, InitializeTenancyForJob> */
    public function middleware(): array
    {
        return [new InitializeTenancyForJob((int) $this->tenantId)];
    }
}
