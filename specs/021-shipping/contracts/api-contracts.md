# API Contracts — Feature 021 Shipping Module

All responses use the `ApiResponseTrait` envelope:
`{ data, success, statusCode, message }`.

## Surfaces

1. Admin — shipments cross-tenant.
2. Tenant — zones/methods/rates CRUD + shipments lifecycle.
3. Vendor — shipments for own sub-orders.
4. User — order shipments + tracking.

---

## 1. Admin surface (`auth:admin-api`)

### `GET /api/admin/v1/shipments`
List shipments cross-tenant.

**Query:** `?status=dispatched&tenantId=2&search=TRACK123&per_page=20`

**200:**
```json
{
  "data": [
    {
      "id": 1,
      "tenant_id": 2,
      "order_id": 88,
      "vendor_id": null,
      "status": "dispatched",
      "carrier": "manual",
      "tracking_number": "TRK-001",
      "tracking_url": "https://t/1",
      "shipping_method_id": 3,
      "shipped_at": "2026-07-04T10:00:00Z",
      "delivered_at": null,
      "created_at": "...",
      "updated_at": "...",
      "tenant": { "id": 2, "name": "Acme" },
      "shipping_method": { "id": 3, "name": "Standard", "type": "flat_rate" }
    }
  ],
  "pagination": { "total": 1, "per_page": 20, "current_page": 1, "last_page": 1, "from": 1, "to": 1 }
}
```

---

## 2. Tenant surface (`auth:tenant-api`)

### Zones

#### `GET /api/tenant/v1/shipping/zones`
**200:** `data: [{ id, name, is_active, sort_order, regions: [{ id, regionable_type, regionable: { id, ... } }] }]`

#### `POST /api/tenant/v1/shipping/zones`
```json
{ "name": "Cairo Zone", "is_active": true, "sort_order": 1,
  "regions": [
    { "regionable_type": "city", "regionable_id": 12 },
    { "regionable_type": "state", "regionable_id": 3 }
  ] }
```
**201:** `{ message: "..." }`
**422:** invalid regionable (e.g. `regionable_type=city`, id not found).

#### `GET|PUT|DELETE /api/tenant/v1/shipping/zones/{zone}`
PUT replaces the regions list (delete-all + insert new within a transaction).
Wrong-tenant zone → **404**.

### Methods (nested under zone for create; flat for read/update/delete)

#### `POST /api/tenant/v1/shipping/zones/{zone}/methods`
```json
{ "name": "Standard", "type": "flat_rate", "is_active": true,
  "sort_order": 1, "estimated_days": 3, "carrier": "manual" }
```

#### `GET|PUT|DELETE /api/tenant/v1/shipping/methods/{method}`
Wrong-tenant → **404**.

### Rates (nested under method for create; flat for update/delete)

#### `POST /api/tenant/v1/shipping/methods/{method}/rates`
```json
{ "min_order_amount": 0, "max_order_amount": 1000,
  "min_weight": null, "max_weight": null, "rate": "15.00", "is_free": false }
```

#### `PUT|DELETE /api/tenant/v1/shipping/rates/{rate}`

### Shipments

#### `GET /api/tenant/v1/shipments`
Filter: `?order_id=88&status=dispatched&per_page=20`.

#### `GET /api/tenant/v1/shipments/{shipment}`
Wrong-tenant → **404**. Includes `events` + `shipping_method`.

#### `PUT /api/tenant/v1/shipments/{shipment}`
```json
{ "status": "dispatched", "carrier": "manual", "tracking_number": "TRK-001",
  "tracking_url": "https://t/1" }
```
Transition to `dispatched` stamps `shipped_at`. Wrong-tenant → **404**.

#### `POST /api/tenant/v1/shipments/{shipment}/tracking`
```json
{ "carrier": "manual", "tracking_number": "TRK-001", "tracking_url": "..." }
```

#### `POST /api/tenant/v1/shipments/{shipment}/events`
```json
{ "status": "in_transit", "description": "Hub scan", "location": "Cairo hub",
  "occurred_at": "2026-07-04T12:00:00Z" }
```
Transition to `delivered` stamps `delivered_at`. Appends a `shipment_events` row.

---

## 3. Vendor surface (`auth:vendor-api`)

Dual-scoped: `tenant_id` from resolved context + `vendor_id` from auth.
Tenant id resolved via `ResolvesTenantContext::resolvedTenantId()` (falls
back to `Auth::guard('vendor-api')->user()->tenant_id`).

### `POST /api/vendor/v1/shipments`
```json
{ "order_id": 88, "shipping_method_id": 3, "carrier": "manual",
  "tracking_number": "TRK-001", "tracking_url": "..." }
```
**Validation:** vendor must own at least one `order_item` in the order
(checked via `order_items → products.vendor_id = $vendor->vendor_id` AND
`products.tenant_id = $tenantId`). Else **404** (Principle I — wrong-scope
looks like not-found).

**201:** returns the created shipment with `vendor_id` stamped.

### `GET /api/vendor/v1/shipments`
Lists shipments where `vendor_id = $vendor->vendor_id` AND
`tenant_id = $tenantId`.

### `GET /api/vendor/v1/shipments/{shipment}`
Wrong-vendor or wrong-tenant → **404**.

### `POST /api/vendor/v1/shipments/{shipment}/tracking`
Same shape as tenant. Wrong-vendor → **404**.

### `POST /api/vendor/v1/shipments/{shipment}/events`
Same shape as tenant. Wrong-vendor → **404**.

---

## 4. User surface (`auth:user-api`)

### `GET /api/user/v1/orders/{order}/shipments`
User must own the order (`orders.user_id = $user->id`). Else **404**.

### `GET /api/user/v1/shipments/{shipment}/tracking`
Returns the shipment + events. Shipment resolved through the user's own
order (join `shipments → orders.user_id = $user->id`). Else **404**.

**200:**
```json
{
  "data": {
    "id": 1, "status": "in_transit", "carrier": "manual",
    "tracking_number": "TRK-001", "tracking_url": "...",
    "shipped_at": "...", "delivered_at": null,
    "events": [
      { "status": "dispatched", "description": "Shipped", "location": null, "occurred_at": "..." },
      { "status": "in_transit", "description": "Hub scan", "location": "Cairo hub", "occurred_at": "..." }
    ]
  }
}
```

---

## 5. Cart binding (consumed, not HTTP)

`Modules\Cart\App\Contracts\ShippingEstimatorInterface::estimate(Cart $cart, array $address): array`

Returns `[{ method: "Standard", rate: "15.00", eta: "3 days" }]` (eta derived
from `shipping_methods.estimated_days`). Empty array when no zone matches.

---

## Service Interfaces (PHP)

```php
// Modules\Shipping\App\Contracts\ShippingZoneServiceInterface
interface ShippingZoneServiceInterface extends BaseServiceInterface {
    public function listForTenant(int $tenantId, array $filters = []): LengthAwarePaginator;
    public function findOneForTenant(int $tenantId, int $id): ShippingZone;
    public function createForTenant(int $tenantId, array $data): ShippingZone;
    public function updateForTenant(int $tenantId, int $id, array $data): bool;
    public function deleteForTenant(int $tenantId, int $id): bool;
    public function syncRegions(ShippingZone $zone, array $regions): void;
}

// Modules\Shipping\App\Contracts\ShippingMethodServiceInterface
interface ShippingMethodServiceInterface extends BaseServiceInterface {
    public function listForTenant(int $tenantId, array $filters = []): LengthAwarePaginator;
    public function listForZone(int $tenantId, int $zoneId): Collection;
    public function findOneForTenant(int $tenantId, int $id): ShippingMethod;
    public function createForZone(int $tenantId, int $zoneId, array $data): ShippingMethod;
    public function updateForTenant(int $tenantId, int $id, array $data): bool;
    public function deleteForTenant(int $tenantId, int $id): bool;
}

// Modules\Shipping\App\Contracts\ShippingRateServiceInterface
interface ShippingRateServiceInterface extends BaseServiceInterface {
    public function listForTenant(int $tenantId, array $filters = []): LengthAwarePaginator;
    public function listForMethod(int $tenantId, int $methodId): Collection;
    public function createForMethod(int $tenantId, int $methodId, array $data): ShippingRate;
    public function findOneForTenant(int $tenantId, int $id): ShippingRate;
    public function updateForTenant(int $tenantId, int $id, array $data): bool;
    public function deleteForTenant(int $tenantId, int $id): bool;
}

// Modules\Shipping\App\Contracts\ShipmentServiceInterface
interface ShipmentServiceInterface extends BaseServiceInterface {
    public function listForTenant(int $tenantId, array $filters = []): LengthAwarePaginator;
    public function findOneForTenant(int $tenantId, int $id): Shipment;
    public function updateForTenant(int $tenantId, int $id, array $data): Shipment;
    public function addTracking(int $tenantId, int $shipmentId, array $data): Shipment;
    public function addEvent(int $tenantId, int $shipmentId, array $data): ShipmentEvent;
    // Vendor-scoped:
    public function listForVendor(int $tenantId, int $vendorId, array $filters = []): LengthAwarePaginator;
    public function findOneForVendor(int $tenantId, int $vendorId, int $id): Shipment;
    public function createForVendor(int $tenantId, int $vendorId, array $data): Shipment;
    public function addTrackingForVendor(int $tenantId, int $vendorId, int $shipmentId, array $data): Shipment;
    public function addEventForVendor(int $tenantId, int $vendorId, int $shipmentId, array $data): ShipmentEvent;
    // User-scoped:
    public function listForUserOrder(int $userId, int $orderId): Collection;
    public function findForUser(int $userId, int $shipmentId): Shipment;
}

// Modules\Shipping\App\Contracts\ShippingCalculatorServiceInterface
interface ShippingCalculatorServiceInterface {
    public function resolveZone(int $tenantId, array $address): ?ShippingZone;
    public function getAvailableMethods(int $tenantId, array $address, float $cartSubtotal, float $cartWeight = 0): array;
    public function calculateRate(ShippingMethod $method, float $cartSubtotal, float $cartWeight = 0): ?ShippingOption;
}
```

`ShippingCalculatorService` *additionally* implements
`Modules\Cart\App\Contracts\ShippingEstimatorInterface` (the `estimate()`
method adapts internal results to the contract's `[{method, rate, eta}]` shape).

---

## Error Matrix

| Case | Status | Body |
|---|---|---|
| Wrong-tenant zone/method/rate/shipment | 404 | `{ message: "...not-found..." }` |
| Wrong-vendor shipment (vendor surface) | 404 | same |
| Wrong-user order/shipment (user surface) | 404 | same |
| Invalid regionable_type / id | 422 | validation errors |
| Invalid status enum | 422 | validation errors |
| Vendor creates shipment for order without own items | 404 | (Principle I — not 403) |
