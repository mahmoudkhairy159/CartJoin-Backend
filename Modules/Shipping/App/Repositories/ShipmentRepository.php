<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Repositories;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Shipping\App\Contracts\ShipmentRepositoryInterface;
use Modules\Shipping\App\Models\Shipment;
use Modules\Shipping\App\Models\ShippingMethod;
use Modules\Tenant\App\Contracts\BranchStaffAccessInterface;

class ShipmentRepository extends CustomBaseRepository implements ShipmentRepositoryInterface
{
    public function model(): string
    {
        return Shipment::class;
    }

    protected function fileFields(): array
    {
        return [];
    }

    public function assertShippingMethod(int $tenantId, mixed $methodId): void
    {
        if ($methodId !== null && ! ShippingMethod::query()->where('tenant_id', $tenantId)->whereKey((int) $methodId)->exists()) {
            throw new ModelNotFoundException;
        }
    }

    public function lockParcelCreation(int $tenantId, int $orderId, ?int $vendorId = null): void
    {
        DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first();

        $branches = app(BranchStaffAccessInterface::class)->currentBranchIds($tenantId);
        $parent = DB::table('orders')->where('tenant_id', $tenantId)->where('id', $orderId)
            ->when($branches !== null, fn ($query) => $query->whereIn('tenant_branch_id', $branches))
            ->when($vendorId !== null, fn ($query) => $query->where('vendor_id', $vendorId))
            ->lockForUpdate()->first();

        if (! $parent) {
            throw new ModelNotFoundException;
        }
    }

    public function findCreation(int $tenantId, int $orderId, string $key, ?int $vendorId = null): ?Shipment
    {
        return $this->scopeForTenant($tenantId)->where('order_id', $orderId)->where('creation_key', $key)
            ->when($vendorId !== null, fn ($query) => $query->where('vendor_id', $vendorId))
            ->lockForUpdate()->first();
    }

    public function lockExisting(int $tenantId, int $id, ?int $vendorId = null): Shipment
    {
        DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first();
        $reference = $this->restrictStaffBranches($this->scopeForTenant($tenantId), $tenantId)->whereKey($id)
            ->when($vendorId !== null, fn ($q) => $q->where('vendor_id', $vendorId))->firstOrFail();
        $order = DB::table('orders')->where('tenant_id', $tenantId)->where('id', $reference->order_id)->lockForUpdate()->first();
        if (! $order || ($reference->vendor_id === null ? null : (int) $reference->vendor_id)
            !== ($order->vendor_id === null ? null : (int) $order->vendor_id)) {
            throw new ModelNotFoundException;
        }

        return $this->scopeForTenant($tenantId)->where('order_id', $reference->order_id)->whereKey($id)
            ->when($vendorId !== null, fn ($q) => $q->where('vendor_id', $vendorId))->lockForUpdate()->firstOrFail();
    }

    /**
     * Tenant-scoped single lookup with the standard detail relations eager-loaded.
     */
    public function findOneForTenant(int $tenantId, int $id): ?Shipment
    {
        return $this->restrictStaffBranches($this->scopeForTenant($tenantId), $tenantId)
            ->where('id', $id)
            ->with(['order', 'shippingMethod', 'vendor', 'events', 'deliveryException'])
            ->first();
    }

    public function restrictStaffBranches(Builder $query, int $tenantId): Builder
    {
        $branches = app(BranchStaffAccessInterface::class)->currentBranchIds($tenantId);
        if ($branches !== null) {
            $query->whereHas('order', fn (Builder $orders) => $orders->where('orders.tenant_id', $tenantId)
                ->whereIn('orders.tenant_branch_id', $branches));
        }

        return $query;
    }

    /**
     * Vendor dual-scoped (tenant_id + vendor_id) single lookup with the vendor
     * detail relations eager-loaded.
     */
    public function findOneForVendor(int $tenantId, int $vendorId, int $id): ?Shipment
    {
        return $this->scopeForTenant($tenantId)
            ->where('vendor_id', $vendorId)
            ->where('id', $id)
            ->with(['order', 'shippingMethod', 'events', 'deliveryException'])
            ->first();
    }

    /**
     * All shipments for an order (no tenant filter — the caller has already
     * verified the user owns the order via the order_items check).
     */
    public function lockUserOrder(int $userId, int $orderId): void
    {
        $tenantId = app(TenantContextInterface::class)->id();
        if (DB::transactionLevel() < 1 || ! $tenantId
            || ! DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first()
            || ! DB::table('orders')->where('tenant_id', $tenantId)->where('user_id', $userId)->where('id', $orderId)->lockForUpdate()->first()) {
            throw new ModelNotFoundException;
        }
    }

    public function requiredQuantity(int $tenantId, int $orderId): int
    {
        return (int) DB::table('order_items')->where('tenant_id', $tenantId)->where('order_id', $orderId)
            ->selectRaw('COALESCE(SUM(CASE WHEN quantity > refunded_qty THEN quantity - refunded_qty ELSE 0 END), 0) AS units')->value('units');
    }

    public function listForOrder(int $orderId): Collection
    {
        return $this->model
            ->where('order_id', $orderId)
            ->where('tenant_id', (int) app(TenantContextInterface::class)->id())
            ->with(['events' => fn ($query) => $query->where('is_test', 0), 'deliveryException'])
            ->get();
    }

    /**
     * A shipment owned by a user (resolved through the order relation).
     */
    public function findForUser(int $userId, int $shipmentId): ?Shipment
    {
        return $this->model
            ->where('id', $shipmentId)
            ->where('tenant_id', (int) app(TenantContextInterface::class)->id())
            ->whereHas('order', function (Builder $q) use ($userId): void {
                $q->where('user_id', $userId);
            })
            ->with(['events' => fn ($query) => $query->where('is_test', 0), 'deliveryException'])
            ->first();
    }

    /**
     * Create a shipment row. Wrapped in the parent's transactional createOne
     * (no file fields on this model).
     */
    public function create(array $data): Shipment
    {
        /** @var Shipment $shipment */
        $shipment = $this->createOne($data);

        return $shipment;
    }

    /**
     * Base tenant scope shared by the tenant/vendor finders.
     */
    protected function scopeForTenant(int $tenantId): Builder
    {
        return $this->model->where('tenant_id', $tenantId);
    }
}
