<?php

declare(strict_types=1);

namespace Modules\Refund\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Modules\Refund\App\Contracts\RefundDetailReadInterface;
use Modules\Refund\App\Contracts\RefundDetailRepositoryInterface;
use Modules\Refund\App\Models\Refund;

final readonly class RefundDetailReadService implements RefundDetailReadInterface
{
    public function __construct(
        private RefundDetailRepositoryInterface $details,
        private TenantContextInterface $tenant,
    ) {}

    public function tenantDetail(Refund $refund): Refund
    {
        $this->assertScope($refund, $this->tenantId());

        return $this->details->loadTenantDetails($refund);
    }

    public function createdForOrder(int $orderId, array $refunds): array
    {
        if ($refunds === []) {
            return [];
        }

        $tenantId = $this->tenantId();
        foreach ($refunds as $refund) {
            $this->assertScope($refund, $tenantId, $orderId);
        }

        return $this->details->loadOrderItems($tenantId, $orderId, $refunds);
    }

    private function tenantId(): int
    {
        return $this->tenant->id() ?? throw new TenantContextMissing(self::class);
    }

    private function assertScope(Refund $refund, int $tenantId, ?int $orderId = null): void
    {
        if ($tenantId !== (int) $refund->tenant_id || ($orderId !== null && $orderId !== (int) $refund->order_id)) {
            throw (new ModelNotFoundException)->setModel(Refund::class, [$refund->id]);
        }
    }
}
