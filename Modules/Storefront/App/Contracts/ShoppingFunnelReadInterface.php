<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Contracts;

use Carbon\CarbonInterface;

interface ShoppingFunnelReadInterface
{
    public function coverage(?int $tenantId, ?int $vendorId, CarbonInterface $asOf): array;

    /** Bounded tenant/vendor-projected admissions. No bearer or personal identity is returned. */
    public function chunk(?int $tenantId, ?int $vendorId, string $fromDay, string $toDay, CarbonInterface $asOf, int $afterId, int $limit = 200): array;
}
