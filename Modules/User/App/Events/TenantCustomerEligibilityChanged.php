<?php

declare(strict_types=1);

namespace Modules\User\App\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

final readonly class TenantCustomerEligibilityChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public int $tenantId) {}
}
