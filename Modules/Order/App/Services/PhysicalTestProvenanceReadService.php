<?php

declare(strict_types=1);

namespace Modules\Order\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Carbon\CarbonInterface;
use InvalidArgumentException;
use Modules\Order\App\Contracts\CohortPurchaseIdentityRepositoryInterface;
use Modules\Order\App\Contracts\PhysicalTestProvenanceReadInterface;

final readonly class PhysicalTestProvenanceReadService implements PhysicalTestProvenanceReadInterface
{
    public function __construct(private CohortPurchaseIdentityRepositoryInterface $orders, private TenantContextInterface $context) {}

    public function forOrders(int $tenantId, array $orderIds, CarbonInterface $exclusiveAsOf): array
    {
        abort_if($tenantId < 1 || ($this->context->id() !== null && $this->context->id() !== $tenantId), 404);
        $ids = array_values(array_unique(array_map('intval', $orderIds)));
        if (count($ids) > 200 || array_filter($ids, fn (int $id): bool => $id < 1)) {
            throw new InvalidArgumentException('Physical provenance reads require at most 200 positive order IDs.');
        }

        return $ids === [] ? [] : $this->orders->physicalTestOrders($tenantId, $ids, $exclusiveAsOf);
    }
}
