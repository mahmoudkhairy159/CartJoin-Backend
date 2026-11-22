<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

final readonly class TenantCanonicalDomainChanged implements ShouldDispatchAfterCommit
{
    public function __construct(public int $tenantId) {}
}
