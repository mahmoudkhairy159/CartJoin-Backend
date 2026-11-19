<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Events;

use Carbon\CarbonImmutable;

/** Synchronous retention hook inside the deletion transaction, before database cascades. */
final readonly class MerchantScopeDeleting
{
    public function __construct(public int $tenantId, public CarbonImmutable $observedAt) {}
}
