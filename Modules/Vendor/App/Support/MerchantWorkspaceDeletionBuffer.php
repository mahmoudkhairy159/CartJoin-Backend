<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Support;

/** Request/job-scoped anonymous records; a fresh before-delete replaces a failed attempt. */
final class MerchantWorkspaceDeletionBuffer
{
    private array $pending = [];

    public function remember(int $tenantId, array $records): void
    {
        $this->pending[$tenantId] = $records;
    }

    public function take(int $tenantId): array
    {
        $records = $this->pending[$tenantId] ?? [];
        unset($this->pending[$tenantId]);

        return $records;
    }
}
