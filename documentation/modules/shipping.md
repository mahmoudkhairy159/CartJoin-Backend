# Shipping Module

## November 2026 operating rules

Checkout requires an available shipping_method_id and validates its cost using the cart shipping estimator. A stale selection returns 422. A quote-service error returns 503 before invoice creation. A valid zero-priced method still succeeds.


> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Implemented (Feature 021) — zones/methods/rates CRUD, rate calculator bound to Cart's ShippingEstimatorInterface, shipment lifecycle with vendor sub-order fulfillment, polymorphic Area linkage, enum-backed types, translatable names. See the [Module Status Matrix](../README.md#module-status-matrix).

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

> **Conventions** (apply to this module — project-wide rules):
> - **Every enum and boolean column is `unsignedTinyInteger`.** Enums are
>   backed by a PHP native enum in `Modules\Shipping/App/Enums/*` and cast on
>   the model via `protected $casts` (`type` → `ShippingMethodType`,
>   `status` → `ShipmentStatus` on both `Shipment` and `ShipmentEvent`).
>   Boolean flags are `0`/`1` with **no** `boolean` cast — `is_active` and
>   `is_free` are read as plain ints (`0`/`1`). Never a MySQL `enum`, never a
>   `string`, never a `'boolean'` cast. Validation for enum fields is
>   `['integer', Rule::in(SomeEnum::values())]`; for flags it is `['integer', 'in:0,1']`.
> - Translatable text (zone/method names + descriptions) is stored in a
>   companion `*_translations` table per locale and managed via
>   `astrotomic/laravel-translatable`. See `ShippingZoneTranslation` /
>   `ShippingMethodTranslation`.
> - Zone regions link polymorphically to the `Area` module's
>   `Country`/`State`/`City` via `regionable_type`/`regionable_id` (morph
>   aliases `country`/`state`/`city` registered in `ShippingServiceProvider`).

| Model | Table | Key Fields |
|---|---|---|
| `ShippingZone` | `shipping_zones` | `tenant_id`, `is_active`, `sort_order` — **name is translatable** (`shipping_zone_translations`) |
| `ShippingZoneTranslation` | `shipping_zone_translations` | `shipping_zone_id`, `locale`, `name` |
| `ShippingZoneRegion` | `shipping_zone_regions` | `shipping_zone_id`, `regionable_type` (morph alias: country\|state\|city), `regionable_id` |
| `ShippingMethod` | `shipping_methods` | `tenant_id`, `shipping_zone_id`, `type` (tinyInt → `ShippingMethodType` enum: 1=flat_rate, 2=weight_based, 3=free, 4=pickup), `is_active`, `sort_order`, `estimated_days`, `carrier` — **name + description are translatable** |
| `ShippingMethodTranslation` | `shipping_method_translations` | `shipping_method_id`, `locale`, `name`, `description` |
| `ShippingRate` | `shipping_rates` | `shipping_method_id`, `tenant_id`, `min_order_amount`, `max_order_amount`, `min_weight`, `max_weight`, `rate`, `is_free` |
| `Shipment` | `shipments` | `tenant_id`, `order_id`, `vendor_id` (nullable, vendor sub-orders), `status` (tinyInt → `ShipmentStatus` enum: 1=pending, 2=picked, 3=packed, 4=dispatched, 5=in_transit, 6=delivered, 7=returned), `carrier`, `tracking_number`, `tracking_url`, `shipping_method_id`, `shipped_at`, `delivered_at` |
| `ShipmentEvent` | `shipment_events` | `shipment_id`, `tenant_id`, `status` (tinyInt → `ShipmentStatus` enum, same set as `Shipment.status`), `description`, `location`, `occurred_at` |

## Services & Contracts

> **Phase note:** `CarrierInterface` and the carrier drivers (`ManualCarrier`,
> `AramexCarrier`, `BostaCarrier`, …) documented in earlier drafts **do not
> exist yet** — carrier API integration is explicitly Phase 2 (see
> `Modules/ShippingProvider/` for the carrier-credential / webhook surface).
> Their absence is by design, not a gap.

| Interface | Implementation |
|---|---|
| `ShipmentServiceInterface` | `ShipmentService` (ships lifecycle + tracking + events; vendor-scoped + tenant-scoped + user-scoped methods) |
| `ShippingCalculatorServiceInterface` | `ShippingCalculatorService` |
| `ShippingMethodServiceInterface` | `ShippingMethodService` |
| `ShippingRateServiceInterface` | `ShippingRateService` |
| `ShippingZoneServiceInterface` | `ShippingZoneService` |

`ShippingCalculatorService` **also** implements Cart's
`ShippingEstimatorInterface`, bound behind
`config('shipping.bind_cart_estimator')` (default `true`) in
`ShippingServiceProvider::registerServices()` — the same DI-bound lazy-port
pattern validated in `045-cart-audit`. `ShipmentService` injects the concrete
`ShipmentRepository` (no repository interface, by design).

### Key Service Methods — ShippingCalculatorService

- `resolveZone(int $tenantId, array $address): ?ShippingZone` — tenant-id-first; city → state → country fallback per `config('shipping.resolution_order')`
- `getAvailableMethods(int $tenantId, array $address, float $cartSubtotal, float $cartWeight = 0): array` — primitive args; returns `ShippingOption[]`
- `calculateRate(ShippingMethod $method, float $cartSubtotal, float $cartWeight = 0): ?ShippingOption`
- `estimate(Cart $cart, array $address): array` — Cart's `ShippingEstimatorInterface` port (the cart-time rate quote entry point)

### Key Service Methods — ShipmentService

- Tenant surface: `listForTenant`, `findOneForTenant`, `updateForTenant`, `addTracking`, `addEvent`
- Vendor surface (dual-scoped tenant_id + vendor_id): `listForVendor`, `findOneForVendor`, `createForVendor`, `addTrackingForVendor`, `addEventForVendor`
- User surface: `listForUserOrder`, `findForUser`
- Protected helpers: `ensureVendorOwnsOrderItems()` (vendor ownership via the `order_items` ⋈ `products` join), `ensureVendorApproved()` (Principle IV — the tenant↔vendor link must be `approved`), `stampDispatched()` / `stampDelivered()` (lifecycle timestamps)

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

Statuses are stored as `tinyInt` and surfaced via the `ShipmentStatus` enum
(`Modules\Shipping\App\Enums\ShipmentStatus`). Labels are localized via
`shipping::app.enums.shipment_status.*` lang keys.

```
PENDING (1)
  └── PICKED (2)        items picked from warehouse
       └── PACKED (3)   items packaged
            └── DISPATCHED (4)   handed to carrier — stamps shipped_at
                 └── IN_TRANSIT (5)   tracking events arriving
                      ├── DELIVERED (6)   confirmed — stamps delivered_at
                      └── RETURNED (7)    returned to sender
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

All four surfaces are `v1`-prefixed. The Vendor surface additionally
**requires** the `X-Tenant-ID` header (validated against an approved
`tenant_vendors` row by the shared `ResolveVendorTenantMiddleware`) — see the
Vendor surface section below.

```
// Admin surface — auth:admin-api (read-only, cross-tenant oversight)
GET              /api/admin/v1/shipments

// Tenant admin surface — auth:tenant-api
GET|POST         /api/tenant/v1/shipping/zones
GET|PUT|DELETE   /api/tenant/v1/shipping/zones/{zone}
GET|POST         /api/tenant/v1/shipping/zones/{zone}/methods
GET|PUT|DELETE   /api/tenant/v1/shipping/methods/{method}
GET|POST         /api/tenant/v1/shipping/methods/{method}/rates
PUT|DELETE       /api/tenant/v1/shipping/rates/{rate}

GET              /api/tenant/v1/shipments
GET|PUT          /api/tenant/v1/shipments/{shipment}
POST             /api/tenant/v1/shipments/{shipment}/tracking  { carrier, tracking_number, url }
POST             /api/tenant/v1/shipments/{shipment}/events    { status (int), description, location }

// Vendor surface — auth:vendor-api + ResolveVendorTenantMiddleware + X-Tenant-ID
GET              /api/vendor/v1/shipments
POST             /api/vendor/v1/shipments
GET              /api/vendor/v1/shipments/{shipment}
POST             /api/vendor/v1/shipments/{shipment}/tracking
POST             /api/vendor/v1/shipments/{shipment}/events    { status (int), description, location }

// user surface — auth:user-api
GET              /api/user/v1/orders/{order}/shipments
GET              /api/user/v1/shipments/{shipment}/tracking
```

> **Carrier webhook surface** (`POST /webhooks/shipping/{carrier}`) is part of
> the Phase 2 carrier integration documented in the Carrier Integration
> section below and is not yet implemented in this module.

## Vendor surface enforcement (Principle I + IV)

The Vendor surface is the only multi-scoped surface in this module. It is
enforced in **two** layers (deliberate defense-in-depth, not duplication):

1. **HTTP edge** — `ResolveVendorTenantMiddleware` (from `Modules/Vendor`,
   built in `030-vendor-audit`) is mounted on the whole `api/vendor` route
   group in `RouteServiceProvider::mapVendorApiRoutes()`. It reads
   `X-Tenant-ID`, coerces it to a positive int, and rejects the request with
   **404** (anti-enumeration — "no relationship", "pending", "rejected", and
   "missing/invalid header" are all indistinguishable) when the header is
   missing/non-numeric OR no `approved` `tenant_vendors` row exists for the
   `(vendor_id, tenant_id)` pair. On success it merges the resolved
   `tenant_id` into the request once.
2. **Service layer** — `ShipmentService::ensureVendorApproved(int $tenantId,
   int $vendorId)` runs as the **first** statement of `listForVendor`,
   `findOneForVendor`, `createForVendor`, `addTrackingForVendor`, and
   `addEventForVendor`, comparing `tenant_vendors.status` against
   `TenantVendorStatus::APPROVED->value` (a tinyint enum — **never** the
   string `'approved'`) and throwing `ModelNotFoundException` (→ 404) when
   absent. The controller maps that to `shipping::app.errors.not-found` /
   404 on every action.

The Vendor controller reads the middleware-merged `tenant_id` lazily per
action (`(int) request()->input('tenant_id') ?: null`) and guards `null`
anyway — never in the constructor (Laravel instantiates controllers once for
middleware gathering before the pipeline runs, so a constructor-captured
value would always be null).

> **Before the 047 audit** the Vendor surface resolved `tenant_id` from a
> nonexistent `VendorAdmin.tenant_id` column via the shared
> `App\Traits\ResolvesTenantContext` trait. `(int) null === 0`, so every
> Vendor Shipping request scoped to tenant `0`: `index` returned an empty
> page, `show`/`addTracking`/`addEvent` 404'd on rows the vendor genuinely
> owned, and `store` 404'd inside `ensureVendorOwnsOrderItems()`. The entire
> Vendor surface was non-functional. The 047 audit mounted the middleware,
> switched the controller to the merged read, fixed the trait's `vendor-api`
> branch to resolve from the request, and added the approval gate.

Revocation semantics: blocking a vendor's approval blocks **new** actions
only — existing shipments remain visible to the Tenant Admin oversight
surface (no approval check on Tenant/Admin/User paths).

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
| `is_active` | tinyint unsigned | default `1` |
| `sort_order` | integer | default `0` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id, is_active)`. **Name is translatable** — see `shipping_zone_translations`.

---

### `shipping_zone_translations`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `shipping_zone_id` | bigint unsigned | FK → shipping_zones, cascade |
| `locale` | varchar(10) | e.g. `en`, `ar` |
| `name` | varchar | translated zone name |

Indexes: `UNIQUE(shipping_zone_id, locale)`, `INDEX(shipping_zone_id)`

---

### `shipping_zone_regions`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `shipping_zone_id` | bigint unsigned | FK → shipping_zones, cascade |
| `regionable_type` | varchar | morph alias (`country` \| `state` \| `city`) — resolves to Area models |
| `regionable_id` | bigint unsigned | morph FK target (Country/State/City id) |

Indexes: `INDEX(shipping_zone_id)`, `INDEX(regionable_type, regionable_id)`

---

### `shipping_methods`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `shipping_zone_id` | bigint unsigned | FK → shipping_zones, cascade |
| `type` | tinyint unsigned | → `ShippingMethodType` enum (1=flat_rate, 2=weight_based, 3=free, 4=pickup). default `1` |
| `is_active` | tinyint unsigned | default `1` |
| `sort_order` | integer | default `0` |
| `estimated_days` | integer | nullable |
| `carrier` | varchar | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id, shipping_zone_id, is_active)`. **Name + description are translatable** — see `shipping_method_translations`.

---

### `shipping_method_translations`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `shipping_method_id` | bigint unsigned | FK → shipping_methods, cascade |
| `locale` | varchar(10) | e.g. `en`, `ar` |
| `name` | varchar | translated method name |
| `description` | text | nullable |

Indexes: `UNIQUE(shipping_method_id, locale)`, `INDEX(shipping_method_id)`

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
| `vendor_id` | bigint unsigned | nullable; soft ref → vendors (vendor sub-orders) |
| `status` | tinyint unsigned | → `ShipmentStatus` enum (1=pending, 2=picked, 3=packed, 4=dispatched, 5=in_transit, 6=delivered, 7=returned). default `1` |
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

Indexes: `INDEX(tenant_id, order_id)`, `INDEX(tenant_id, status)`, `INDEX(tenant_id, vendor_id)`, `INDEX(tracking_number)`

---

### `shipment_events`

Append-only audit log.

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `shipment_id` | bigint unsigned | FK → shipments, cascade |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `status` | tinyint unsigned | → `ShipmentStatus` enum (same 1=pending … 7=returned set as `shipments.status`). *(Before the 047 audit this was a `varchar` with a free-form `string` validation rule; assigning a slug onto `Shipment::$status` — an int-backed enum cast — raised an uncaught TypeError (raw 500) and `stampDelivered()` never fired. Now `tinyInt` + cast + `integer`/`Rule::in(...)` validation + `status_label`.)* |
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
- As a **vendor admin whose approval for a tenant has been revoked**, I want to be blocked from creating or updating shipments for that tenant, so that a suspended relationship can't keep touching that tenant's orders.
  - Acceptance: a Vendor Admin MUST have an `approved` `tenant_vendors` link (`TenantVendorStatus::APPROVED`) for the active workspace before any shipment action (`index`/`show`/`store`/`addTracking`/`addEvent`); otherwise the action returns **404** (anti-enumeration). Revocation blocks **new** actions only — existing shipments stay visible to Tenant Admin oversight. (047 audit.)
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

## Tenancy Ownership (Feature 077)

Zones, methods, rates, shipments, and shipment events are `T`; translations and zone-region links are `P→T`.


## Physical fulfillment and partial obligations

Use [packing manifests](shipping-packing.md), [retained evidence](shipping-evidence.md)
and [default-off coordination](shipping-fulfillment-projection.md) for current
quantity, confirmation, buyer progress and reasoned retry contracts. Tenant-only
physical confirmation and reconciliation retry have separate permissions;
platform reads stay read-only and vendor claims are not independent delivery
proof. Retained partial handoff protects existing physical obligations before
whole-order status advances, without implying payment collection.
