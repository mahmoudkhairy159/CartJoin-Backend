<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Repositories;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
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

        return DB::table('order_fulfillment_receipts')->where('tenant_id', $tenantId)->where('order_id', $orderId)
            ->when(! $includeTest, fn ($query) => $query->where('is_test', 0))
            ->whereIn('target_status', [4, 5])->exists()
            || DB::table('shipment_fulfillment_evidence')->where('tenant_id', $tenantId)->where('order_id', $orderId)
                ->when(! $includeTest, fn ($query) => $query->where('is_test', 0))
                ->where('status', '>=', ShipmentStatus::DISPATCHED->value)->exists();
    }

    public function hasForInvoice(int $tenantId, int $invoiceId): bool
    {
        $this->guard($tenantId);

        return DB::transaction(function () use ($tenantId, $invoiceId): bool {
            DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first();
            $orders = DB::table('orders')->where('tenant_id', $tenantId)->where('invoice_id', $invoiceId)
                ->orderBy('id')->lockForUpdate()->pluck('id');

            return DB::table('order_fulfillment_receipts')->where('tenant_id', $tenantId)->whereIn('order_id', $orders)
                ->whereIn('target_status', [4, 5])->exists()
                || DB::table('shipment_fulfillment_evidence')->where('tenant_id', $tenantId)->whereIn('order_id', $orders)
                    ->where('status', '>=', ShipmentStatus::DISPATCHED->value)->exists();
        }, 3);
    }

    private function guard(int $tenantId): void
    {
        if ($tenantId < 1 || app(TenantContextInterface::class)->id() !== $tenantId) {
            throw new ModelNotFoundException;
        }
    }
}
