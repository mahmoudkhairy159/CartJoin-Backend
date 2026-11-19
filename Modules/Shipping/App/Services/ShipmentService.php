<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Shipping\App\Contracts\FulfillmentAssessmentServiceInterface;
use Modules\Shipping\App\Contracts\PackingManifestServiceInterface;
use Modules\Shipping\App\Contracts\ShipmentServiceInterface;
use Modules\Shipping\App\Enums\FulfillmentActorType;
use Modules\Shipping\App\Enums\ShipmentStatus;
use Modules\Shipping\App\Events\ShipmentStatusChanged;
use Modules\Shipping\App\Models\Shipment;
use Modules\Shipping\App\Models\ShipmentEvent;
use Modules\Shipping\App\Repositories\ShipmentEventRepository;
use Modules\Shipping\App\Repositories\ShipmentRepository;
use Modules\Vendor\App\Enums\TenantVendorStatus;

class ShipmentService extends BaseService implements ShipmentServiceInterface
{
    public function __construct(
        private readonly ShipmentRepository $shipmentRepository,
        private readonly ShipmentEventRepository $eventRepository,
        private readonly PackingManifestServiceInterface $packing,
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->shipmentRepository;
    }

    // ---------------------------------------------------------------------
    // Tenant-scoped
    // ---------------------------------------------------------------------

    public function listForTenant(int $tenantId, array $filters = []): LengthAwarePaginator
    {
        $filters = array_merge($filters, ['tenantId' => $tenantId]);

        return $this->shipmentRepository
            ->getAll(filters: $filters, with: ['order', 'shippingMethod', 'vendor', 'events'])
            ->paginate(15);
    }

    public function findOneForTenant(int $tenantId, int $id): Shipment
    {
        $shipment = $this->shipmentRepository->findOneForTenant($tenantId, $id);

        if (! $shipment) {
            throw new ModelNotFoundException(__('shipping::app.errors.not-found'));
        }

        return $shipment;
    }

    public function createForTenant(int $tenantId, array $data): Shipment
    {
        return DB::transaction(function () use ($tenantId, $data): Shipment {
            $parent = $this->packing->prepareParcelCreation((int) $data['order_id'], FulfillmentActorType::TENANT);
            if ((int) $parent->tenant_id !== $tenantId) {
                throw new ModelNotFoundException;
            }
            $method = $data['shipping_method_id'] ?? $parent->shipping_selection['id'] ?? null;
            $this->shipmentRepository->assertShippingMethod($tenantId, $method);
            $shipment = $this->shipmentRepository->create(['tenant_id' => $tenantId, 'order_id' => $parent->id,
                'vendor_id' => $parent->vendor_id, 'status' => $data['status'] ?? ShipmentStatus::PENDING,
                'carrier' => $data['carrier'] ?? null, 'tracking_number' => $data['tracking_number'] ?? null,
                'tracking_url' => $data['tracking_url'] ?? null, 'shipping_method_id' => $method]);
            $this->stampDispatched($shipment);
            $this->stampDelivered($shipment);
            $shipment->save();
            if ($shipment->status !== ShipmentStatus::PENDING) {
                $this->dispatchStatusChanged($shipment, ShipmentStatus::PENDING);
            }

            return $shipment->fresh(['order', 'shippingMethod', 'vendor', 'events']);
        });
    }

    public function updateForTenant(int $tenantId, int $id, array $data): Shipment
    {
        $shipment = $this->findOneForTenant($tenantId, $id);

        DB::transaction(function () use ($shipment, $data): void {
            $shipment = $this->shipmentRepository->lockExisting((int) $shipment->tenant_id, (int) $shipment->id);
            $this->assertNotVoided($shipment);
            $this->applyLifecycleUpdate($shipment, $data);
        });

        return $shipment->fresh(['order', 'shippingMethod', 'vendor', 'events']);
    }

    public function addTracking(int $tenantId, int $shipmentId, array $data): Shipment
    {
        $shipment = $this->findOneForTenant($tenantId, $shipmentId);

        DB::transaction(function () use ($shipment, $data): void {
            $shipment = $this->shipmentRepository->lockExisting((int) $shipment->tenant_id, (int) $shipment->id);
            $this->assertNotVoided($shipment);
            $shipment->fill([
                'carrier' => $data['carrier'] ?? $shipment->carrier,
                'tracking_number' => $data['tracking_number'] ?? $shipment->tracking_number,
                'tracking_url' => $data['tracking_url'] ?? $shipment->tracking_url,
            ]);
            $this->stampDispatched($shipment);
            $shipment->save();
        });

        return $shipment->fresh(['order', 'shippingMethod', 'vendor', 'events']);
    }

    public function addEvent(int $tenantId, int $shipmentId, array $data): ShipmentEvent
    {
        $shipment = $this->findOneForTenant($tenantId, $shipmentId);

        return DB::transaction(function () use ($shipment, $data): ShipmentEvent {
            $shipment = $this->shipmentRepository->lockExisting((int) $shipment->tenant_id, (int) $shipment->id);
            $this->assertNotVoided($shipment);
            $event = $this->persistEvent($shipment, $data);

            // Sync the shipment's status from the event when present.
            if (! empty($data['status'])) {
                $from = $shipment->status;
                $shipment->status = $data['status'];
                $this->stampDelivered($shipment);
                $shipment->save();
                $this->dispatchStatusChanged($shipment, $from);
            }

            return $event;
        });
    }

    // ---------------------------------------------------------------------
    // Vendor-scoped (dual-scoped tenant_id + vendor_id)
    // ---------------------------------------------------------------------

    public function listForVendor(int $tenantId, int $vendorId, array $filters = []): LengthAwarePaginator
    {
        $this->ensureVendorApproved($tenantId, $vendorId);

        $filters = array_merge($filters, [
            'tenantId' => $tenantId,
            'vendorId' => $vendorId,
        ]);

        return $this->shipmentRepository
            ->getAll(filters: $filters, with: ['order', 'shippingMethod', 'events'])
            ->paginate(15);
    }

    public function findOneForVendor(int $tenantId, int $vendorId, int $id): Shipment
    {
        $this->ensureVendorApproved($tenantId, $vendorId);

        $shipment = $this->shipmentRepository->findOneForVendor($tenantId, $vendorId, $id);

        if (! $shipment) {
            throw new ModelNotFoundException(__('shipping::app.errors.not-found'));
        }

        return $shipment;
    }

    public function createForVendor(int $tenantId, int $vendorId, array $data): Shipment
    {
        // Approve the vendor↔tenant link first (Principle IV), then verify the
        // vendor owns at least one order item in the order (Principle I —
        // wrong-scope looks like not-found, returns 404 path).
        $this->ensureVendorApproved($tenantId, $vendorId);
        $this->ensureVendorOwnsOrderItems($tenantId, $vendorId, (int) $data['order_id']);

        return DB::transaction(function () use ($tenantId, $vendorId, $data): Shipment {
            $parent = $this->packing->prepareParcelCreation((int) $data['order_id'], FulfillmentActorType::VENDOR);
            if ((int) $parent->tenant_id !== $tenantId || (int) $parent->vendor_id !== $vendorId) {
                throw new ModelNotFoundException;
            }
            $method = $data['shipping_method_id'] ?? $parent->shipping_selection['id'] ?? null;
            $this->shipmentRepository->assertShippingMethod($tenantId, $method);
            $shipment = $this->shipmentRepository->create([
                'tenant_id' => $tenantId,
                'order_id' => (int) $data['order_id'],
                'vendor_id' => $vendorId,
                'status' => $data['status'] ?? ShipmentStatus::PENDING,
                'carrier' => $data['carrier'] ?? null,
                'tracking_number' => $data['tracking_number'] ?? null,
                'tracking_url' => $data['tracking_url'] ?? null,
                'shipping_method_id' => $method,
            ]);

            // Stamp shipped_at if a tracking number was supplied up-front.
            $this->stampDispatched($shipment);
            $shipment->save();

            if ($shipment->status !== ShipmentStatus::PENDING) {
                $this->dispatchStatusChanged($shipment, ShipmentStatus::PENDING);
            }

            return $shipment->fresh(['order', 'shippingMethod', 'events']);
        });
    }

    public function addTrackingForVendor(int $tenantId, int $vendorId, int $shipmentId, array $data): Shipment
    {
        $this->ensureVendorApproved($tenantId, $vendorId);

        // Reuse the tenant path after verifying vendor ownership.
        $shipment = $this->findOneForVendor($tenantId, $vendorId, $shipmentId);

        DB::transaction(function () use ($shipment, $data): void {
            $shipment = $this->shipmentRepository->lockExisting((int) $shipment->tenant_id, (int) $shipment->id, (int) $shipment->vendor_id);
            $this->assertNotVoided($shipment);
            $shipment->fill([
                'carrier' => $data['carrier'] ?? $shipment->carrier,
                'tracking_number' => $data['tracking_number'] ?? $shipment->tracking_number,
                'tracking_url' => $data['tracking_url'] ?? $shipment->tracking_url,
            ]);
            $this->stampDispatched($shipment);
            $shipment->save();
        });

        return $shipment->fresh(['order', 'shippingMethod', 'events']);
    }

    public function addEventForVendor(int $tenantId, int $vendorId, int $shipmentId, array $data): ShipmentEvent
    {
        $this->ensureVendorApproved($tenantId, $vendorId);

        $shipment = $this->findOneForVendor($tenantId, $vendorId, $shipmentId);

        return DB::transaction(function () use ($shipment, $data): ShipmentEvent {
            $shipment = $this->shipmentRepository->lockExisting((int) $shipment->tenant_id, (int) $shipment->id, (int) $shipment->vendor_id);
            $this->assertNotVoided($shipment);
            $event = $this->persistEvent($shipment, $data);

            if (! empty($data['status'])) {
                $from = $shipment->status;
                $shipment->status = $data['status'];
                $this->stampDelivered($shipment);
                $shipment->save();
                $this->dispatchStatusChanged($shipment, $from);
            }

            return $event;
        });
    }

    // ---------------------------------------------------------------------
    // User-scoped
    // ---------------------------------------------------------------------

    public function listForUserOrder(int $userId, int $orderId): Collection
    {
        // Resolve through the user's own order (Principle I — wrong-user → empty/404).
        $owns = DB::table('orders')
            ->where('id', $orderId)
            ->where('user_id', $userId)
            ->where('tenant_id', app(TenantContextInterface::class)->id())
            ->exists();

        if (! $owns) {
            throw new ModelNotFoundException(__('shipping::app.errors.not-found'));
        }

        return $this->shipmentRepository->listForOrder($orderId);
    }

    public function progressForUserOrder(int $userId, int $orderId): array
    {
        // Purchase ownership is checked in the current storefront, never signup tenant_id.
        return DB::transaction(function () use ($userId, $orderId): array {
            $this->shipmentRepository->lockUserOrder($userId, $orderId);
            $assessment = app(FulfillmentAssessmentServiceInterface::class)
                ->forOrder(app(TenantContextInterface::class)->id(), $orderId);
            $parcels = array_map(fn ($p) => ['shipment_id' => $p['shipment_id'], 'quantity' => $p['quantity'],
                'dispatched' => $p['dispatched'], 'delivered' => $p['delivered'],
                'dispatched_at' => $p['dispatched_at']?->toIso8601String(), 'delivered_at' => $p['delivered_at']?->toIso8601String()],
                $assessment->isTest ? [] : $assessment->parcels);

            $required = $assessment->packingComplete && $assessment->parcels !== []
                ? array_sum(array_column($assessment->parcels, 'quantity'))
                : $this->shipmentRepository->requiredQuantity(app(TenantContextInterface::class)->id(), $orderId);

            return ['required_quantity' => $required,
                'packing_complete' => $assessment->packingComplete, 'all_dispatched' => ! $assessment->isTest && $assessment->allDispatched,
                'all_delivered' => ! $assessment->isTest && $assessment->allDelivered, 'is_test' => $assessment->isTest,
                'dispatched_quantity' => array_sum(array_column(array_filter($parcels, fn ($p) => $p['dispatched']), 'quantity')),
                'delivered_quantity' => array_sum(array_column(array_filter($parcels, fn ($p) => $p['delivered']), 'quantity')),
                'dispatched_at' => $assessment->isTest ? null : $assessment->dispatchedAt?->toIso8601String(),
                'delivered_at' => $assessment->isTest ? null : $assessment->deliveredAt?->toIso8601String(),
                'parcels' => $parcels];
        }, 3);
    }

    public function findForUser(int $userId, int $shipmentId): Shipment
    {
        $shipment = $this->shipmentRepository->findForUser($userId, $shipmentId);

        if (! $shipment) {
            throw new ModelNotFoundException(__('shipping::app.errors.not-found'));
        }

        return $shipment;
    }

    // ---------------------------------------------------------------------
    // Shared helpers
    // ---------------------------------------------------------------------

    protected function assertNotVoided(Shipment $shipment): void
    {
        if ($shipment->voided_at !== null) {
            throw ValidationException::withMessages(['shipment' => __('shipping::app.fulfillment.errors.void')]);
        }
    }

    /** Apply a tenant lifecycle update and stamp its operational timestamps. */
    protected function applyLifecycleUpdate(Shipment $shipment, array $data): void
    {
        $from = $shipment->status;
        $shipment->fill([
            'status' => $data['status'] ?? $shipment->status,
            'carrier' => $data['carrier'] ?? $shipment->carrier,
            'tracking_number' => $data['tracking_number'] ?? $shipment->tracking_number,
            'tracking_url' => $data['tracking_url'] ?? $shipment->tracking_url,
        ]);

        $this->stampDispatched($shipment);
        $this->stampDelivered($shipment);

        $shipment->save();
        $this->dispatchStatusChanged($shipment, $from);
    }

    protected function dispatchStatusChanged(Shipment $shipment, ShipmentStatus $from): void
    {
        $to = $shipment->status;
        if ($to === $from) {
            return;
        }

        DB::afterCommit(fn () => ShipmentStatusChanged::dispatch($shipment->fresh(), $from, $to));
    }

    protected function stampDispatched(Shipment $shipment): void
    {
        if ($shipment->status === ShipmentStatus::DISPATCHED && ! $shipment->shipped_at) {
            $shipment->shipped_at = now();
        }
    }

    protected function stampDelivered(Shipment $shipment): void
    {
        if ($shipment->status === ShipmentStatus::DELIVERED && ! $shipment->delivered_at) {
            $shipment->delivered_at = now();
        }
    }

    protected function persistEvent(Shipment $shipment, array $data): ShipmentEvent
    {
        return $this->eventRepository->create([
            'shipment_id' => $shipment->id,
            'tenant_id' => $shipment->tenant_id,
            'status' => $data['status'],
            'description' => $data['description'] ?? null,
            'location' => $data['location'] ?? null,
            'occurred_at' => $data['occurred_at'] ?? now(),
        ]);
    }

    /**
     * Verify the vendor owns the order via the frozen `orders.vendor_id`
     * snapshot (checkout creates exactly one order per vendor, AUTH-001).
     *
     * @throws ModelNotFoundException when the order is not this vendor's
     *                                (Principle I — wrong-scope → 404, not 403).
     */
    protected function ensureVendorOwnsOrderItems(int $tenantId, int $vendorId, int $orderId): void
    {
        $owns = DB::table('orders')
            ->where('id', $orderId)
            ->where('tenant_id', $tenantId)
            ->where('vendor_id', $vendorId)
            ->exists();

        if (! $owns) {
            throw new ModelNotFoundException(__('shipping::app.errors.not-found'));
        }
    }

    /**
     * Verify the (tenant_id, vendor_id) pair has an `approved` tenant_vendors
     * link before allowing any Vendor shipment action.
     *
     * Constitution Principle IV: every vendor-facing request MUST be dual-scoped
     * AND the tenant↔vendor link MUST be `approved`. The
     * ResolveVendorTenantMiddleware already enforces this at the HTTP edge; this
     * service-layer check is defense-in-depth (the business rule lives here, not
     * in the controller — see research.md's layering rationale). A revoked or
     * non-approved relationship looks like not-found → 404, never 403
     * (anti-enumeration — "no relationship", "pending", and "rejected" are
     * indistinguishable). `tenant_vendors.status` is a tinyint column backed by
     * the TenantVendorStatus enum, so the comparison uses the enum case value,
     * never a string literal.
     *
     * Note: this blocks NEW actions only. Existing shipments remain visible to
     * the Tenant Admin oversight surface (no approval check on Tenant/Admin/User
     * paths).
     *
     * @throws ModelNotFoundException when the vendor's link for the tenant is
     *                                not approved (Principle IV → 404, not 403).
     */
    protected function ensureVendorApproved(int $tenantId, int $vendorId): void
    {
        $approved = DB::table('tenant_vendors')
            ->where('tenant_id', $tenantId)
            ->where('vendor_id', $vendorId)
            ->where('status', TenantVendorStatus::APPROVED->value)
            ->exists();

        if (! $approved) {
            throw new ModelNotFoundException(__('shipping::app.errors.not-found'));
        }
    }
}
