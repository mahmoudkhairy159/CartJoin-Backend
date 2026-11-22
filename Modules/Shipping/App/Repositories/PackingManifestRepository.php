<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Repositories;

use Modules\Tenant\App\Contracts\BranchStaffAccessInterface;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Admin\App\Models\Admin;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Shipping\App\Contracts\PackingManifestRepositoryInterface;
use Modules\Shipping\App\DTOs\FulfillmentContext;
use Modules\Shipping\App\Enums\FulfillmentActorType;
use Modules\Shipping\App\Enums\ShipmentStatus;
use Modules\Shipping\App\Models\FulfillmentProjectionRequest;
use Modules\Shipping\App\Models\FulfillmentProjectionRetry;
use Modules\Shipping\App\Models\Shipment;
use Modules\Shipping\App\Models\ShipmentFulfillmentEvent;
use Modules\Shipping\App\Models\ShipmentFulfillmentManifest;
use Modules\Shipping\App\Models\ShipmentItemAllocation;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Prettus\Repository\Eloquent\BaseRepository;

final class PackingManifestRepository extends BaseRepository implements PackingManifestRepositoryInterface
{
    public function model(): string
    {
        return ShipmentFulfillmentManifest::class;
    }

    public function projection(Order $order): ?array
    {
        $request = FulfillmentProjectionRequest::query()
            ->where('tenant_id', $order->tenant_id)->where('order_id', $order->id)->first();

        return $request ? ['state' => $request->state->value, 'attempts' => $request->attempts,
            'blockers' => $request->blockers, 'available_at' => $request->available_at?->toIso8601String(),
            'pending_changes' => $request->requested_generation > $request->processed_generation] : null;
    }

    public function retryHistory(Order $order): array
    {
        return FulfillmentProjectionRetry::query()->where('tenant_id', $order->tenant_id)
            ->where('order_id', $order->id)->orderByDesc('id')->limit(20)->get()
            ->map(fn ($receipt) => ['id' => (int) $receipt->id, 'actor_id' => (int) $receipt->actor_id,
                'reason' => $receipt->reason, 'previous_projection' => $receipt->previous_projection,
                'recorded_at' => $receipt->recorded_at->toIso8601String()])->all();
    }

    public function retryByRequest(Order $order, string $key): ?FulfillmentProjectionRetry
    {
        return FulfillmentProjectionRetry::query()->where('tenant_id', $order->tenant_id)
            ->where('order_id', $order->id)->where('idempotency_key', $key)->first();
    }

    public function recordRetry(Order $order, array $data): FulfillmentProjectionRetry
    {
        return FulfillmentProjectionRetry::create(['tenant_id' => $order->tenant_id, 'order_id' => $order->id, ...$data]);
    }

    public function actor(FulfillmentContext $context): Model
    {
        $actor = match ($context->type) {
            FulfillmentActorType::PLATFORM => Admin::query()->with('role')->find($context->actorId),
            FulfillmentActorType::TENANT => TenantAdmin::query()->where('tenant_id', $context->tenantId)
                ->with(['role' => fn ($q) => $q->where('tenant_id', $context->tenantId)])->find($context->actorId),
            FulfillmentActorType::VENDOR => VendorAdmin::query()->where('vendor_id', $context->vendorId)
                ->with(['role' => fn ($q) => $q->where('vendor_id', $context->vendorId)])->find($context->actorId),
            default => null,
        };
        if (! $actor || (int) $actor->is_active !== 1 || (int) $actor->blocked !== 0 || $actor->getAttribute('deleted_by_user_at') !== null) {
            throw new AuthorizationException;
        }
        if ($context->type === FulfillmentActorType::VENDOR && ! DB::table('tenant_vendors as link')
            ->join('vendors as vendor', 'vendor.id', '=', 'link.vendor_id')
            ->where('link.tenant_id', $context->tenantId)->where('link.vendor_id', $context->vendorId)
            ->where('link.status', TenantVendorStatus::APPROVED->value)->where('vendor.is_active', 1)->exists()) {
            throw new ModelNotFoundException;
        }

        return $actor;
    }

    public function order(FulfillmentContext $context, int $id, bool $lock = false): Order
    {
        $branches = $context->tenantId === null ? null : app(BranchStaffAccessInterface::class)->currentBranchIds($context->tenantId);
        return Order::query()->whereKey($id)
            ->when($context->tenantId !== null, fn ($q) => $q->where('tenant_id', $context->tenantId))
            ->when($branches !== null, fn ($query) => $query->whereIn('tenant_branch_id', $branches))
            ->when($context->type === FulfillmentActorType::VENDOR, fn ($q) => $q->where('vendor_id', $context->vendorId))
            ->when($lock, fn ($q) => $q->lockForUpdate())->firstOrFail();
    }

    public function lockTenant(int $tenantId): void
    {
        if (! DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first()) {
            throw new ModelNotFoundException;
        }
    }

    public function manifest(Order $order, bool $lock = false): ?ShipmentFulfillmentManifest
    {
        return ShipmentFulfillmentManifest::query()->where('tenant_id', $order->tenant_id)->where('order_id', $order->id)
            ->when($lock, fn ($q) => $q->lockForUpdate())->first();
    }

    public function createManifest(Order $order): ShipmentFulfillmentManifest
    {
        return ShipmentFulfillmentManifest::create(['tenant_id' => $order->tenant_id, 'order_id' => $order->id])->fresh();
    }

    public function items(Order $order, bool $lock = false): Collection
    {
        return OrderItem::query()->where('tenant_id', $order->tenant_id)->where('order_id', $order->id)->orderBy('id')
            ->when($lock, fn ($q) => $q->lockForUpdate())->get();
    }

    public function parcels(Order $order, bool $lock = false): Collection
    {
        return Shipment::query()->where('tenant_id', $order->tenant_id)->where('order_id', $order->id)->orderBy('id')
            ->when($lock, fn ($q) => $q->lockForUpdate())->get();
    }

    public function allocations(Order $order): Collection
    {
        return ShipmentItemAllocation::query()->where('tenant_id', $order->tenant_id)->where('order_id', $order->id)
            ->orderBy('shipment_id')->orderBy('order_item_id')->get();
    }

    public function replaceAllocations(ShipmentFulfillmentManifest $manifest, array $rows): void
    {
        ShipmentItemAllocation::query()->where('tenant_id', $manifest->tenant_id)->where('order_id', $manifest->order_id)
            ->where('manifest_id', $manifest->id)->delete();
        foreach ($rows as $row) {
            ShipmentItemAllocation::create(['tenant_id' => $manifest->tenant_id, 'order_id' => $manifest->order_id,
                'manifest_id' => $manifest->id, ...$row]);
        }
    }

    public function saveManifest(ShipmentFulfillmentManifest $manifest, array $data): void
    {
        $manifest->fill($data)->save();
    }

    public function parcelEvidence(int $tenantId, int $orderId, array $shipmentIds): Collection
    {
        return DB::table('shipment_fulfillment_evidence')->where('tenant_id', $tenantId)->where('order_id', $orderId)
            ->whereIn('shipment_id', $shipmentIds)->select('shipment_id')->selectRaw('MAX(id) AS last_evidence_id')
            ->selectRaw('MAX(CASE WHEN status >= ? THEN 1 ELSE 0 END) AS has_handoff', [ShipmentStatus::DISPATCHED->value])
            ->selectRaw('MAX(CASE WHEN status IN (?, ?) AND is_test = 0 THEN 1 ELSE 0 END) AS has_live_handoff',
                [ShipmentStatus::DISPATCHED->value, ShipmentStatus::IN_TRANSIT->value])
            ->selectRaw('MAX(is_test) AS has_test')->groupBy('shipment_id')->get()->keyBy('shipment_id');
    }

    public function record(ShipmentFulfillmentManifest $manifest, array $data): ShipmentFulfillmentEvent
    {
        return ShipmentFulfillmentEvent::create(['tenant_id' => $manifest->tenant_id, 'order_id' => $manifest->order_id,
            'manifest_id' => $manifest->id, ...$data]);
    }

    public function eventByRequest(ShipmentFulfillmentManifest $manifest, string $key): ?ShipmentFulfillmentEvent
    {
        return ShipmentFulfillmentEvent::query()->where('tenant_id', $manifest->tenant_id)->where('order_id', $manifest->order_id)
            ->where('manifest_id', $manifest->id)->where('idempotency_key', $key)->first();
    }

    public function events(Order $order, ?int $beforeId = null): Collection
    {
        return ShipmentFulfillmentEvent::query()->where('tenant_id', $order->tenant_id)->where('order_id', $order->id)
            ->when($beforeId !== null, fn ($q) => $q->where('id', '<', $beforeId))->orderByDesc('id')->limit(100)->get();
    }

    public function voidParcel(Shipment $shipment, string $reason): void
    {
        $shipment->forceFill(['voided_at' => now(), 'voided_reason' => $reason])->save();
        ShipmentItemAllocation::query()->where('tenant_id', $shipment->tenant_id)->where('order_id', $shipment->order_id)
            ->where('shipment_id', $shipment->id)->delete();
    }
}
