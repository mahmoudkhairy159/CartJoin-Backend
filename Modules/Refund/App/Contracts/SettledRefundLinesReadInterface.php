<?php

declare(strict_types=1);

namespace Modules\Refund\App\Contracts;

use Illuminate\Database\Query\Builder;

interface SettledRefundLinesReadInterface
{
    /** @return list<array{id:int,refund_id:int,order_id:int,order_item_id:int,gross_amount:string,settled_at:string}> */
    public function forVendor(int $tenantId, int $vendorId, int $currencyId, string $from, string $to, ?Builder $posted = null): array;

    /** Finite original refund/item references, at most 200; no mutable product ownership. */
    public function forOriginalItems(int $tenantId, int $vendorId, int $currencyId, array $references): array;

    public function forOrderItems(int $tenantId, int $vendorId, int $currencyId, array $orderItemIds): array;

    /** Proven chronology for a single original line. Pre-snapshot rows may lack a frozen item owner. */
    public function forFeeReversal(int $tenantId, int $vendorId, int $currencyId, int $orderId, int $orderItemId): array;

    public function succeededGrossForItem(int $tenantId, int $orderId, int $orderItemId, int $currencyId): string;

    /** True only for actual succeeded matching original lines whose frozen owner is absent or differs from the expected vendor. */
    public function hasUnprovenOwner(int $tenantId, int $vendorId, int $currencyId, array $orderItemIds, ?string $from = null, ?string $to = null): bool;

    /** @param list<int>|Builder $orderItemIds Scoped, single-column original item query or a finite list. */
    public function firstUnprovenOwner(int $tenantId, int $vendorId, int $currencyId, array|Builder $orderItemIds, ?string $from = null, ?string $to = null): ?array;
}
