<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Repositories;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Order\App\Contracts\PhysicalHandoffReadInterface;
use Modules\Shipping\App\Enums\ShipmentStatus;
use Modules\Shipping\App\Models\ShipmentFulfillmentEvidence;
use Prettus\Repository\Eloquent\BaseRepository;

final class PhysicalHandoffRepository extends BaseRepository implements PhysicalHandoffReadInterface
{
    public function model(): string
    {
        return ShipmentFulfillmentEvidence::class;
    }

    public function hasForOrder(int $tenantId, int $orderId, bool $includeTest = true): bool
    {
        $this->guard($tenantId);

        return $this->receipts($tenantId, $includeTest)->where('order_id', $orderId)->exists()
            || $this->shipments($tenantId, $includeTest)->where('order_id', $orderId)->exists();
    }

    public function hasForInvoice(int $tenantId, int $invoiceId): bool
    {
        $this->guard($tenantId);

        return DB::transaction(function () use ($tenantId, $invoiceId): bool {
            DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first();
            $orders = DB::table('orders')->where('tenant_id', $tenantId)->where('invoice_id', $invoiceId)
                ->orderBy('id')->lockForUpdate()->pluck('id');

            return $this->receipts($tenantId)->whereIn('order_id', $orders)->exists()
                || $this->shipments($tenantId)->whereIn('order_id', $orders)->exists();
        }, 3);
    }

    public function ordersWithHandoff(int $tenantId, array $orderIds): array
    {
        $this->guard($tenantId);

        return $this->receipts($tenantId)->whereIn('order_id', $orderIds)->select('order_id')
            ->union($this->shipments($tenantId)->whereIn('order_id', $orderIds)->select('order_id'))
            ->pluck('order_id')->map(static fn ($id): int => (int) $id)->all();
    }

    public function invoicesWithHandoff(int $tenantId, array $invoiceIds): array
    {
        $this->guard($tenantId);

        return DB::table('orders')->where('tenant_id', $tenantId)->whereIn('invoice_id', $invoiceIds)
            ->where(function (Builder $query) use ($tenantId): void {
                $query->whereExists($this->receipts($tenantId)->whereColumn('order_id', 'orders.id')->selectRaw('1'))
                    ->orWhereExists($this->shipments($tenantId)->whereColumn('order_id', 'orders.id')->selectRaw('1'));
            })->distinct()->pluck('invoice_id')->map(static fn ($id): int => (int) $id)->all();
    }

    private function receipts(int $tenantId, bool $includeTest = true): Builder
    {
        return DB::table('order_fulfillment_receipts')->where('tenant_id', $tenantId)
            ->when(! $includeTest, fn ($query) => $query->where('is_test', 0))->whereIn('target_status', [4, 5]);
    }

    private function shipments(int $tenantId, bool $includeTest = true): Builder
    {
        return DB::table('shipment_fulfillment_evidence')->where('tenant_id', $tenantId)
            ->when(! $includeTest, fn ($query) => $query->where('is_test', 0))
            ->where('status', '>=', ShipmentStatus::DISPATCHED->value);
    }

    private function guard(int $tenantId): void
    {
        if ($tenantId < 1 || app(TenantContextInterface::class)->id() !== $tenantId) {
            throw new ModelNotFoundException;
        }
    }
}
