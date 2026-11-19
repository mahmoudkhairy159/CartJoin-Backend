<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Support;

use Modules\Tenant\App\Models\Tenant;

/** Request/job-scoped and weakly keyed: failed SQL deletion publishes no retained marker. */
final class MerchantDeletionEvidenceBuffer
{
    private \WeakMap $pending;

    public function __construct()
    {
        $this->pending = new \WeakMap;
    }

    public function remember(Tenant $tenant, ?array $record): void
    {
        $this->pending[$tenant] = $record;
    }

    public function take(Tenant $tenant): ?array
    {
        $record = $this->pending[$tenant] ?? null;
        unset($this->pending[$tenant]);

        return $record;
    }
}
