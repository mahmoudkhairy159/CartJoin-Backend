# Shipping Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Scaffolded — module folder exists; routes/controllers are stubs. See the [Module Status Matrix](../README.md#module-status-matrix).

**Namespace**: `Modules\Shipping`
**Guards**: `auth:admin-api`, `auth:tenant-api`, `auth:vendor-api`, `auth:user-api`, public (carrier webhooks)
**Route files**: `admin-api.php`, `tenant-api.php`, `vendor-api.php`, `user-api.php`
**Priority**: P1 — needed for shipping estimation at cart time and checkout

## Responsibility

Manages the full shipping infrastructure: zone definition (geographic regions),
shipping methods per zone, rate rules per method, shipment record creation and
lifecycle management, tracking updates, and optional carrier API integration.
The `ShippingCalculatorService` resolves applicable methods and rates given a
User address and cart contents.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `ShippingZone` | `shipping_zones` | `tenant_id`, `name`, `is_active`, `sort_order` |
| `ShippingZoneRegion` | `shipping_zone_regions` | `shipping_zone_id`, `region_type` (country\|state\|city), `region_id` |
| `ShippingMethod` | `shipping_methods` | `tenant_id`, `shipping_zone_id`, `name`, `type` (flat_rate\|weight_based\|free\|pickup), `is_active`, `sort_order`, `estimated_days`, `carrier` |
| `ShippingRate` | `shipping_rates` | `shipping_method_id`, `tenant_id`, `min_order_amount`, `max_order_amount`, `min_weight`, `max_weight`, `rate`, `is_free` |
| `Shipment` | `shipments` | `tenant_id`, `order_id`, `status` (pending\|picked\|packed\|dispatched\|in_transit\|delivered\|returned), `carrier`, `tracking_number`, `tracking_url`, `shipping_method_id`, `shipped_at`, `delivered_at` |
| `ShipmentEvent` | `shipment_events` | `shipment_id`, `tenant_id`, `status`, `description`, `location`, `occurred_at` |

## Services & Contracts

| Interface | Implementation |
|---|---|
| `ShippingServiceInterface` | `ShippingService` |
| `ShippingCalculatorServiceInterface` | `ShippingCalculatorService` |
| `CarrierInterface` | `ManualCarrier`, `AramexCarrier`, `BostaCarrier` (future) |

### Key Service Methods — ShippingCalculatorService
- `resolveZone(array $address, int $tenantId): ?ShippingZone` — city → state → country fallback
- `getAvailableMethods(Cart $cart, array $address): Collection` — returns `ShippingOptionCollection`
- `calculateRate(ShippingMethod $method, Cart $cart): float`

### Key Service Methods — ShippingService
- `createShipment(Order $order, int $methodId): Shipment`
- `updateStatus(Shipment $shipment, string $status, array $meta = []): Shipment`
- `addTracking(Shipment $shipment, string $carrier, string $trackingNumber, ?string $trackingUrl): Shipment`
- `addEvent(Shipment $shipment, array $eventData): ShipmentEvent`
- `handleCarrierWebhook(Request $request, string $carrier): void`

## Zone Resolution Algorithm

```
Given: User address (city_id, state_id, country_id)

1. Find zones with a matching city_id in shipping_zone_regions
2. If none → find zones with matching state_id
3. If none → find zones with matching country_id
4. If none → no shipping available for this address → return empty collection
```

First matching zone wins. For each matched zone, return all active methods with
computed rates for the current cart.

## Shipment Status Lifecycle

```
pending
  └── picked       (items picked from warehouse)
       └── packed   (items packaged)
            └── dispatched   (handed to carrier)
                 └── in_transit   (tracking events arriving)
                      ├── delivered   (confirmed delivered)
                      └── returned    (returned to sender)
```

Every transition creates a `shipment_events` record.

## ACL Permission Keys (`config/acl.php`)

```
shipping.zones.manage
shipping.methods.manage
shipping.rates.manage
shipping.shipments.show
shipping.shipments.update
shipping.export
```

## API Endpoints

```
// Admin surface
GET              /api/admin/shipments           (cross-tenant)

// Tenant admin surface
GET|POST         /api/tenant/shipping/zones
GET|PUT|DELETE   /api/tenant/shipping/zones/{zone}
GET|POST         /api/tenant/shipping/zones/{zone}/methods
GET|PUT|DELETE   /api/tenant/shipping/methods/{method}
GET|POST         /api/tenant/shipping/methods/{method}/rates
PUT|DELETE       /api/tenant/shipping/rates/{rate}

GET              /api/tenant/shipments
GET|PUT          /api/tenant/shipments/{shipment}
POST             /api/tenant/shipments/{shipment}/tracking  { carrier, tracking_number, url }
POST             /api/tenant/shipments/{shipment}/events    { status, description, location }

// user surface
GET              /api/user/orders/{order}/shipments
GET              /api/user/shipments/{shipment}/tracking

// Carrier webhook surface (public, signature-verified)
POST             /webhooks/shipping/{carrier}
```

## Carrier Integration

**Phase 1 (Manual)**: Tenant admin enters tracking numbers manually.

**Phase 2 (API)**: Carrier drivers implement `CarrierInterface`:
```php
interface CarrierInterface
{
    public function createShipment(ShipmentDTO $dto): ShipmentResult;
    public function trackShipment(string $trackingNumber): TrackingStatus;
    public function cancelShipment(string $providerShipmentId): bool;
}
```
Supported carriers (future): Aramex, DHL, FedEx, Bosta, J&T.

Carrier webhooks follow the same idempotency and queuing pattern as payment
webhooks (`shipment_events.idempotency_key`).

## Domain Events

| Event | Fired When | Listener Action |
|---|---|---|
| `ShipmentCreated` | Shipment record created | — |
| `ShipmentStatusUpdated` (dispatched) | Status → dispatched | Email + push + SMS to User |
| `ShipmentDelivered` | Status → delivered | Push to User, update order |

## Database Tables

### `shipping_zones`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `name` | varchar | — |
| `is_active` | tinyint unsigned | default `1` |
| `sort_order` | integer | default `0` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id, is_active)`

---

### `shipping_zone_regions`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `shipping_zone_id` | bigint unsigned | FK → shipping_zones, cascade |
| `region_type` | enum(country, state, city) | default `country` |
| `region_id` | bigint unsigned | soft ref (no FK) |

Indexes: `INDEX(shipping_zone_id)`

---

### `shipping_methods`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `shipping_zone_id` | bigint unsigned | FK → shipping_zones, cascade |
| `name` | varchar | — |
| `type` | enum(flat_rate, weight_based, free, pickup) | default `flat_rate` |
| `is_active` | tinyint unsigned | default `1` |
| `sort_order` | integer | default `0` |
| `estimated_days` | integer | nullable |
| `carrier` | varchar | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id, shipping_zone_id, is_active)`

---

### `shipping_rates`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `shipping_method_id` | bigint unsigned | FK → shipping_methods, cascade |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `min_order_amount` | decimal(10,2) | nullable |
| `max_order_amount` | decimal(10,2) | nullable |
| `min_weight` | decimal(10,3) | nullable |
| `max_weight` | decimal(10,3) | nullable |
| `rate` | decimal(10,2) | default `0` |
| `is_free` | tinyint unsigned | default `0` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(shipping_method_id)`, `INDEX(tenant_id)`

---

### `shipments`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `order_id` | bigint unsigned | soft ref (no FK) |
| `status` | enum(pending, picked, packed, dispatched, in_transit, delivered, returned) | default `pending` |
| `carrier` | varchar | nullable |
| `tracking_number` | varchar | nullable; indexed |
| `tracking_url` | varchar | nullable |
| `shipping_method_id` | bigint unsigned | nullable; soft ref (no FK) |
| `shipped_at` | timestamp | nullable |
| `delivered_at` | timestamp | nullable |
| `created_by_id` | bigint unsigned | nullable (nullableMorphs) |
| `created_by_type` | varchar | nullable (nullableMorphs) |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id, order_id)`, `INDEX(tenant_id, status)`, `INDEX(tracking_number)`

---

### `shipment_events`

Append-only audit log.

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `shipment_id` | bigint unsigned | FK → shipments, cascade |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `status` | varchar | — |
| `description` | text | nullable |
| `location` | varchar | nullable |
| `occurred_at` | timestamp | nullable |
| `created_at` | timestamp | useCurrent (append-only, no updated_at) |

Indexes: `INDEX(shipment_id)`

---

## Dependencies

`Core`, `Tenant`, `Area`, `Order`, `Notification`

---

## Shipping — Business Feature Brief

### Problem & outcome

Buyers need accurate rates and tracking; a marketplace needs per-vendor shipment origins and policies. Outcome: tenant-defined zones/methods/rates, checkout rate quoting per vendor group, shipment records with tracking, and vendor-executed fulfillment within granted branches.

### Primary actors & permissions

| Actor | Guard | Capabilities | Data scope |
|-------|-------|--------------|------------|
| Tenant Admin | `auth:tenant-api` | Zones, methods, rates CRUD; oversee all shipments | Own tenant |
| Vendor Admin | `auth:vendor-api` | Create/update shipments for own sub-orders; set origin from granted branches; add tracking | Own vendor + current tenant |
| User | `auth:user-api` | Rate preview at checkout; track own shipments | Own orders |
| Platform Admin | `auth:admin-api` | Cross-tenant oversight | All tenants |

### Vendor-admin user stories (MVP)

- As a **vendor admin**, I want to mark my sub-order shipped with carrier + tracking number, so that buyers get live status.
  - Acceptance: shipment rows dual-scoped; creating a shipment transitions the sub-order to `shipped` and notifies the buyer; other vendors' sub-orders → **404**.
- As a **buyer**, I want per-vendor shipping costs visible before payment, so that split-order totals are transparent.
  - Acceptance: checkout quotes one rate per vendor group using that vendor's origin and the tenant's zone/rate tables; totals recompute if address changes.
- As a **tenant admin**, I want zone-based flat/weight/price-tier rates, so that common models work without carrier APIs (carrier-live rates → ShippingProvider, Phase 2).

### Marketplace-specific scenarios

- **Single-seller tenant** — one shipment group; tenant fulfills from default branch.
- **Multi-vendor tenant** — N shipments per order; each vendor's SLA tracked separately; one late vendor doesn't block others' delivery statuses.
- **Vendor on multiple tenants** — origins and rates resolve per workspace; no cross-tenant defaults.

### Notifications & audit

Buyer notified on shipped/in-transit/delivered (webhook or manual updates); tenant on SLA breach. Audit: shipment status history with actor.

### KPIs / reports

On-time-ship rate per vendor, average shipping cost, delivery-time distribution, tracking-coverage %.

### Risks & edge cases

Address edited after rate quote (re-quote before payment, lock at placement); free-shipping thresholds across vendor groups (tenant-funded — allocation rule needed); undeliverable/returned-to-sender flow feeding OrderReturn; dimensional weight support deferred.

### Open decisions

1. Who pays shipping on multi-vendor orders — per-vendor charge lines (recommended) or blended?
2. Buyer-visible split: show per-vendor shipping lines or one aggregated line?
