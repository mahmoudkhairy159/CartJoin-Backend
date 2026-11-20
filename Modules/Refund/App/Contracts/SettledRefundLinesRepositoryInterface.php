<?php

declare(strict_types=1);

namespace Modules\Refund\App\Contracts;

use Illuminate\Database\Query\Builder;

interface SettledRefundLinesRepositoryInterface
{
    public function forVendor(int $tenantId, int $vendorId, int $currencyId, string $from, string $to, ?Builder $posted = null): array;

    public function forOriginalItems(int $tenantId, int $vendorId, int $currencyId, array $references): array;

    public function forOrderItems(int $tenantId, int $vendorId, int $currencyId, array $orderItemIds): array;

    public function forFeeReversal(int $tenantId, int $vendorId, int $currencyId, int $orderId, int $orderItemId): array;

    public function succeededGrossForItem(int $tenantId, int $orderId, int $orderItemId, int $currencyId): string;

    /** True only for actual succeeded matching original lines whose frozen owner is absent or differs from the expected vendor. */
    public function hasUnprovenOwner(int $tenantId, int $vendorId, int $currencyId, array $orderItemIds, ?string $from = null, ?string $to = null): bool;

    public function firstUnprovenOwner(int $tenantId, int $vendorId, int $currencyId, array|Builder $orderItemIds, ?string $from = null, ?string $to = null): ?array;
}
