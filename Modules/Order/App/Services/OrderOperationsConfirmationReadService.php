<?php

declare(strict_types=1);

namespace Modules\Order\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Carbon\CarbonImmutable;
use Modules\Order\App\Contracts\OrderOperationsConfirmationReadInterface;
use Modules\Order\App\Contracts\OrderOperationsReceiptRepositoryInterface;

final readonly class OrderOperationsConfirmationReadService implements OrderOperationsConfirmationReadInterface
{
    public function __construct(private OrderOperationsReceiptRepositoryInterface $repository, private TenantContextInterface $context) {}

    public function forOrder(int $tenantId, int $orderId, CarbonImmutable $confirmedAt): ?array
    {
        abort_unless($this->context->id() === null || $this->context->id() === $tenantId, 404);

        return $this->repository->confirmation($tenantId, $orderId, $confirmedAt);
    }

    public function sourceCoverage(?int $tenantId, ?int $vendorId, CarbonImmutable $knowledgeAsOf): array
    {
        abort_unless(($tenantId === null && $vendorId === null && $this->context->id() === null)
            || ($tenantId !== null && ($this->context->id() === null || $this->context->id() === $tenantId)), 404);

        return $this->repository->confirmationCoverage($tenantId, $vendorId, $knowledgeAsOf);
    }
}
