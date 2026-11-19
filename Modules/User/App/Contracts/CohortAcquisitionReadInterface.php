<?php

declare(strict_types=1);

namespace Modules\User\App\Contracts;

interface CohortAcquisitionReadInterface
{
    public function counts(?int $tenantId, string $from, string $toExclusive, string $asOf): array;
}
