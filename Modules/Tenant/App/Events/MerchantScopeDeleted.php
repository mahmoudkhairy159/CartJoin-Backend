<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Events;

use Carbon\CarbonImmutable;

/** Successful SQL deletion only; emitted synchronously in the owning deletion transaction. */
final readonly class MerchantScopeDeleted
{
    public function __construct(public int $tenantId, public CarbonImmutable $observedAt) {}
}
