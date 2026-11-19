<?php

declare(strict_types=1);

namespace Modules\Cart\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Modules\Cart\App\Contracts\CartMeasurementReadInterface;
use Modules\Cart\App\Repositories\CartRepository;

final readonly class CartMeasurementReadService implements CartMeasurementReadInterface
{
    public function __construct(private CartRepository $carts, private TenantContextInterface $context) {}

    public function snapshot(int $userId, int $tenantId): ?array
    {
        abort_unless($this->context->id() === $tenantId, 404);

        return $this->carts->measurementSnapshot($tenantId, $userId);
    }
}
