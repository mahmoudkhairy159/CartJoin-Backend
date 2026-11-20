<?php

declare(strict_types=1);

namespace Modules\Refund\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Modules\Refund\App\Contracts\SettledRefundLinesReadInterface;
use Modules\Refund\App\Contracts\SettledRefundLinesRepositoryInterface;

final readonly class SettledRefundLinesService implements SettledRefundLinesReadInterface
{
    public function __construct(private SettledRefundLinesRepositoryInterface $repository, private TenantContextInterface $context) {}

    public function forVendor(int $tenantId, int $vendorId, int $currencyId, string $from, string $to, ?Builder $posted = null): array
    {
        abort_unless($tenantId > 0 && $vendorId > 0 && $currencyId > 0 && ($this->context->id() === null || $this->context->id() === $tenantId), 404);
        $start = CarbonImmutable::parse($from, 'UTC')->utc();
        $end = CarbonImmutable::parse($to, 'UTC')->utc();
        if ($end->lte($start)) {
            throw new \InvalidArgumentException('Refund settlement window must be half open and positive.');
        }

        return $this->repository->forVendor($tenantId, $vendorId, $currencyId,
            $start->format($start->micro === 0 ? 'Y-m-d H:i:s' : 'Y-m-d H:i:s.u'), $end->format($end->micro === 0 ? 'Y-m-d H:i:s' : 'Y-m-d H:i:s.u'), $posted);
    }

    public function forOriginalItems(int $tenantId, int $vendorId, int $currencyId, array $references): array
    {
        abort_unless($tenantId > 0 && $vendorId > 0 && $currencyId > 0 && ($this->context->id() === null || $this->context->id() === $tenantId), 404);
        abort_unless(count($references) <= 200 && array_filter($references, fn ($ref) => ! is_array($ref) || ! is_int($ref['refund_id'] ?? null)
            || ! is_int($ref['order_item_id'] ?? null) || $ref['refund_id'] < 1 || $ref['order_item_id'] < 1) === [], 422);

        return $this->repository->forOriginalItems($tenantId, $vendorId, $currencyId, $references);
    }

    public function forOrderItems(int $tenantId, int $vendorId, int $currencyId, array $orderItemIds): array
    {
        abort_unless($tenantId > 0 && $vendorId > 0 && $currencyId > 0 && ($this->context->id() === null || $this->context->id() === $tenantId), 404);
        abort_unless(count($orderItemIds) <= 200 && array_filter($orderItemIds, fn ($id) => ! is_int($id) || $id < 1) === [], 422);

        return $this->repository->forOrderItems($tenantId, $vendorId, $currencyId, $orderItemIds);
    }

    public function succeededGrossForItem(int $tenantId, int $orderId, int $orderItemId, int $currencyId): string
    {
        abort_unless($tenantId > 0 && $orderId > 0 && $orderItemId > 0 && $currencyId > 0 && ($this->context->id() === null || $this->context->id() === $tenantId), 404);

        return $this->repository->succeededGrossForItem($tenantId, $orderId, $orderItemId, $currencyId);
    }

    public function forFeeReversal(int $tenantId, int $vendorId, int $currencyId, int $orderId, int $orderItemId): array
    {
        abort_unless($tenantId > 0 && $vendorId > 0 && $currencyId > 0 && $orderId > 0 && $orderItemId > 0
            && ($this->context->id() === null || $this->context->id() === $tenantId), 404);

        return $this->repository->forFeeReversal($tenantId, $vendorId, $currencyId, $orderId, $orderItemId);
    }

    public function hasUnprovenOwner(int $tenantId, int $vendorId, int $currencyId, array $orderItemIds, ?string $from = null, ?string $to = null): bool
    {
        return $this->firstUnprovenOwner($tenantId, $vendorId, $currencyId, $orderItemIds, $from, $to) !== null;
    }

    public function firstUnprovenOwner(int $tenantId, int $vendorId, int $currencyId, array|Builder $orderItemIds, ?string $from = null, ?string $to = null): ?array
    {
        abort_unless($tenantId > 0 && $vendorId > 0 && $currencyId > 0 && ($this->context->id() === null || $this->context->id() === $tenantId), 404);
        if (is_array($orderItemIds)) {
            abort_unless(count($orderItemIds) <= 200 && array_filter($orderItemIds, fn ($id) => ! is_int($id) || $id < 1) === [], 422);
        }
        if (($from === null) !== ($to === null)) {
            throw new \InvalidArgumentException('Both window bounds are required.');
        }
        if ($from !== null) {
            $start = CarbonImmutable::parse($from, 'UTC')->utc();
            $end = CarbonImmutable::parse($to, 'UTC')->utc();
            if ($end->lte($start)) {
                throw new \InvalidArgumentException('Positive half-open window required.');
            }
            $from = $start->format($start->micro === 0 ? 'Y-m-d H:i:s' : 'Y-m-d H:i:s.u');
            $to = $end->format($end->micro === 0 ? 'Y-m-d H:i:s' : 'Y-m-d H:i:s.u');
        }

        return $this->repository->firstUnprovenOwner($tenantId, $vendorId, $currencyId, $orderItemIds, $from, $to);
    }
}
