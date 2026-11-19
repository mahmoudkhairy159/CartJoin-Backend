<?php

declare(strict_types=1);

namespace Modules\Order\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Support\Facades\DB;
use Modules\Order\App\Contracts\OrderOperationsPlacementInterface;
use Modules\Order\App\Contracts\OrderOperationsReceiptRepositoryInterface;

final readonly class OrderOperationsPlacementService implements OrderOperationsPlacementInterface
{
    public function __construct(private TenantContextInterface $context, private OrderOperationsProducerContext $producer, private OrderOperationsReceiptRepositoryInterface $repository) {}

    public function retain(int $tenantId, int $orderId): void
    {
        abort_unless($this->context->id() === $tenantId, 404);
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('Placement acknowledgement belongs to the producer transaction.');
        }
        // Creation observer is authoritative. An acknowledgement cannot invent a legacy receipt.
        abort_unless($this->repository->hasPlacement($tenantId, $orderId), 409);
    }

    public function bindInvoice(int $tenantId, array $orderIds, int $invoiceId): void
    {
        abort_unless($this->context->id() === $tenantId, 404);
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('Original invoice binding belongs to the placement transaction.');
        }
        abort_unless($invoiceId > 0 && count($orderIds) > 0 && count($orderIds) <= 200, 422);
        $this->repository->bindInvoice($tenantId, $orderIds, $invoiceId,
            fn (int $orderId): bool => $this->producer->ownsPlacement($tenantId, $orderId));
    }
}
