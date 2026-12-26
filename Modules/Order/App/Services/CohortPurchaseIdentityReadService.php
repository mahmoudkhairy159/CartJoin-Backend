<?php

declare(strict_types=1);

namespace Modules\Order\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Modules\Order\App\Contracts\CohortPurchaseIdentityReadInterface;
use Modules\Order\App\Contracts\CohortPurchaseIdentityRepositoryInterface;

final readonly class CohortPurchaseIdentityReadService implements CohortPurchaseIdentityReadInterface
{
    public function __construct(private CohortPurchaseIdentityRepositoryInterface $repository, private TenantContextInterface $context) {}

    public function chunk(?int $tenantId, ?int $vendorId, int $afterId, int $limit = 200): array
    {
        abort_unless(($tenantId === null && $vendorId === null) || ($tenantId !== null && $this->context->id() === $tenantId), 404);

        return $this->repository->chunk($tenantId, $vendorId, max(0, $afterId), max(1, min(200, $limit)));
    }
}
