<?php

declare(strict_types=1);

namespace Modules\Order\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Carbon\CarbonInterface;
use DomainException;
use Modules\Order\App\Contracts\CartRecoveryPurchaseReadInterface;
use Modules\Order\App\Contracts\CartRecoveryPurchaseRepositoryInterface;

final class CartRecoveryPurchaseReadService implements CartRecoveryPurchaseReadInterface
{
    public function __construct(
        private readonly CartRecoveryPurchaseRepositoryInterface $purchases,
        private readonly TenantContextInterface $context,
    ) {}

    public function hasAfter(int $tenantId, int $userId, CarbonInterface $observedActionAt): bool
    {
        if ($tenantId < 1 || $userId < 1 || $this->context->id() !== $tenantId) {
            // A broken background context must not become permission to send.
            throw new DomainException('Cart recovery requires the owning tenant context and customer.');
        }

        return $this->purchases->existsSince($tenantId, $userId, $observedActionAt);
    }
}
