<?php

declare(strict_types=1);

namespace Modules\Order\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Modules\Order\App\Contracts\CohortPurchasePlacementInterface;
use Modules\Order\App\Repositories\CohortPurchaseIdentityRepository;

final readonly class CohortPurchasePlacementService implements CohortPurchasePlacementInterface
{
    public function __construct(private CohortPurchaseIdentityRepository $repository, private TenantContextInterface $context) {}

    public function attachInvoice(int $tenantId, int $orderId, int $invoiceId): void
    {
        abort_unless($tenantId > 0 && $orderId > 0 && $invoiceId > 0 && ($this->context->id() === null || $this->context->id() === $tenantId), 404);
        $this->repository->attachInvoice($tenantId, $orderId, $invoiceId);
    }
}
