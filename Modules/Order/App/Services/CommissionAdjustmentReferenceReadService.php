<?php

declare(strict_types=1);

namespace Modules\Order\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Modules\Order\App\Contracts\CommissionAdjustmentReferenceReadInterface;
use Modules\Order\App\Contracts\CommissionAdjustmentReferenceRepositoryInterface;

final readonly class CommissionAdjustmentReferenceReadService implements CommissionAdjustmentReferenceReadInterface
{
    public function __construct(private CommissionAdjustmentReferenceRepositoryInterface $repository, private TenantContextInterface $context) {}

    public function matches(int $tenantId, int $vendorId, int $currencyId, ?int $orderId, ?int $orderItemId): bool
    {
        abort_unless($tenantId > 0 && ($this->context->id() === null || $this->context->id() === $tenantId), 404);
        if ($vendorId < 1 || $currencyId < 1 || ($orderId !== null && $orderId < 1) || ($orderItemId !== null && $orderItemId < 1)) {
            return false;
        }
        if ($orderId === null && $orderItemId === null) {
            return true;
        }

        return $this->repository->matches($tenantId, $vendorId, $currencyId, $orderId, $orderItemId);
    }
}
