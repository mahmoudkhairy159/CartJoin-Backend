<?php

declare(strict_types=1);

namespace Modules\User\App\Contracts;

interface CohortAcquisitionRepositoryInterface
{
    public function counts(?int $tenantId, string $from, string $end, string $asOf): array;
}
