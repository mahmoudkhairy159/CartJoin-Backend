<?php

declare(strict_types=1);

namespace Modules\User\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Modules\User\App\Contracts\CohortAcquisitionReadInterface;
use Modules\User\App\Contracts\CohortAcquisitionRepositoryInterface;

final readonly class CohortAcquisitionReadService implements CohortAcquisitionReadInterface
{
    public function __construct(private CohortAcquisitionRepositoryInterface $repository, private TenantContextInterface $context) {}

    public function counts(?int $tenantId, string $from, string $toExclusive, string $asOf): array
    {
        abort_unless($tenantId === null || $this->context->id() === $tenantId, 404);

        return $this->repository->counts($tenantId, $from, $toExclusive, $asOf);
    }
}
