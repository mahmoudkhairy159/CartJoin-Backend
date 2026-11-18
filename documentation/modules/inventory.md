# Inventory Module

## November 2026 operating rules

Order settlement counts confirmed units by variant, confirms active holds and reserves missing units after expiry. A replay preserves confirmed movements. Insufficient stock rolls back the child settlement and holds it for review.


> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Implemented — atomic reservation engine, Admin/Tenant/Vendor surfaces, scheduled expiry sweep, and domain events/listeners are all in place. See the [Module Status Matrix](../README.md#module-status-matrix).

**Namespace**: `Modules\Inventory`
**Guards**: `auth:admin-api`, `auth:tenant-api`, `auth:vendor-api`
**Route files**: `admin-api.php`, `tenant-api.php`, `vendor-api.php`
**Priority**: P1 — must exist before Order checkout can reserve stock

## Responsibility

Manages stock levels for every product variant across every tenant inventory
location. Provides atomic reservation logic (prevents oversell), tracks all
stock movements for audit, supports manual adjustments, and sends low-stock
notifications when available stock drops below a configured threshold.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `InventoryLocation` | `inventory_locations` | `tenant_id`, `name`, `type` (warehouse\|store\|virtual), `tenant_branch_id` (nullable FK → `tenant_branches`), `is_active` |
| `InventoryBalance` | `inventory_balances` | `tenant_id`, `variant_id`, `location_id`, `on_hand`, `reserved`, `low_stock_threshold` |
| `InventoryReservation` | `inventory_reservations` | `tenant_id`, `variant_id`, `location_id`, `referenceable_type`, `referenceable_id`, `quantity`, `expires_at`, `status` (active\|released\|confirmed) |
| `InventoryMovement` | `inventory_movements` | `tenant_id`, `variant_id`, `location_id`, `type` (in\|out\|transfer\|adjustment), `quantity`, `reason`, `reference_type`, `reference_id`, `created_by_id`, `created_by_type` |
| `InventoryAdjustment` | `inventory_adjustments` | `tenant_id`, `location_id`, `reason`, `notes`, `status` (pending\|applied), `created_by_id`, `created_by_type` |
| `InventoryAdjustmentItem` | `inventory_adjustment_items` | `adjustment_id`, `variant_id`, `quantity_before`, `quantity_change`, `quantity_after` |

> `available = on_hand - reserved` — computed field, not stored.

## Services & Contracts

`CheckoutStockReadInterface::available(tenantId, variantId, quantity)` exposes read-only current availability for reminder eligibility. It requires the exact resolved tenant and owned variant/product, selects the oldest active inventory location by ID (any location type, matching `InventoryService::getDefaultLocation`), and checks that location's `on_hand - reserved` against a positive integer quantity. Missing location/balance, invalid inputs and inconsistent ownership return false. Secondary/inactive stock is never substituted or summed. The read creates no default location, balance, reservation or movement. It is not a stock guarantee: checkout must still reserve atomically and revalidate current availability.

| Interface | Implementation |
|---|---|
| `InventoryServiceInterface` | `InventoryService` |
| `InventoryLocationServiceInterface` | `InventoryLocationService` |
| `InventoryVariantServiceInterface` | `InventoryVariantService` (vendor catalog lookup via `InventoryVariantRepositoryInterface`) |

### Key Service Methods
- `initBalance(ProductVariant $variant, ?int $locationId = null): InventoryBalance` — called on variant creation
- `reserve(int $variantId, int $qty, $referenceable): InventoryReservation` — atomic, throws `InsufficientStockException`
- `releaseReservation(InventoryReservation $reservation): void`
- `confirmReservation(InventoryReservation $reservation): void` — converts to `out` movement
- `adjust(InventoryAdjustment $adjustment): void` — applies adjustment items
- `transfer(int $variantId, int $fromLocationId, int $toLocationId, int $qty): void`
- `getBalance(int $variantId, int $tenantId): InventoryBalance`
- `getLowStockItems(int $tenantId): Collection`

## Atomic Reservation Pattern

```sql
UPDATE inventory_balances
SET reserved = reserved + :qty
WHERE tenant_id = :tid
  AND variant_id = :vid
  AND location_id = :lid
  AND (on_hand - reserved) >= :qty
```

If 0 rows updated → stock insufficient → throw `InsufficientStockException` → checkout aborts.
This prevents oversell without application-level locks.

## Stock Movement Types

Movement types are the `InventoryMovementType` backed enum (`unsignedTinyInteger`):

| Case | Value | Trigger | on_hand change |
|---|---|---|---|
| `IN` | 1 | Stock received (purchase order / import) | +qty |
| `OUT` | 2 | Order fulfilled (reservation confirmed) | -qty |
| `TRANSFER` | 3 | Generic transfer movement | ± |
| `ADJUSTMENT` | 4 | Generic manual adjustment | ± |
| `RETURN` | 5 | Refund processed, item returned | +qty |
| `TRANSFER_IN` | 6 | Stock transferred from another location | +qty |
| `TRANSFER_OUT` | 7 | Stock transferred to another location | -qty |
| `ADJUSTMENT_IN` | 8 | Manual adjustment positive | +qty |
| `ADJUSTMENT_OUT` | 9 | Manual adjustment negative | -qty |

Every movement creates an `inventory_movements` record for the immutable audit log.

## ACL Permission Keys (`config/acl.php`)

```
inventory.locations.manage
inventory.balances.show
inventory.adjustments.create
inventory.movements.show
inventory.export
```

## API Endpoints

```
// Admin surface
GET              /api/admin/inventory/balances     (cross-tenant view)

// Tenant admin surface
GET|POST         /api/tenant/inventory/locations
GET|PUT|DELETE   /api/tenant/inventory/locations/{location}

GET              /api/tenant/inventory/balances
GET              /api/tenant/inventory/balances/{variant}

POST             /api/tenant/inventory/adjustments
GET              /api/tenant/inventory/adjustments
GET              /api/tenant/inventory/adjustments/{adjustment}

GET              /api/tenant/inventory/movements
GET              /api/tenant/inventory/movements/{variant}

GET              /api/tenant/inventory/export
```

### Vendor variant lookup

`GET /api/vendor/v1/inventory/variants?search=&page=&per_page=`
(`vendor-api.inventory.variants.index`) requires `auth:vendor-api`, an approved
`X-Tenant-ID` workspace, and `vendorPermission:inventory.adjustments.create`.
It lists catalog variants belonging to the authenticated vendor and current
tenant, including variants with no inventory balance. The lookup is read-only.

`search` matches SKU, translated product/variant names, and translated option
labels. Each item contains `variant_id`, `product_id`, `product_name`,
`variant_name`, and `sku`. Names use the current locale and normal translation
fallback; an unnamed variant uses its option labels joined with ` / `, then SKU.
Stock quantities remain available through balances (which are per location).

The response uses `{data: {data: [...], pagination: {total, count, per_page,
current_page, total_pages}}, success, statusCode, message}`. `page` starts at 1;
`per_page` defaults to 15 and accepts 1–100. Invalid query parameters use the
standard 422 validation envelope inherited from `BaseFormRequest`.

## Scheduled Jobs

| Job | Schedule | Purpose |
|---|---|---|
| `ReleaseExpiredReservationsJob` | Every minute | Find `expires_at <= NOW()`, release and decrement `reserved` |

## Domain Events

| Event | Fired When | Listener Action |
|---|---|---|
| `StockReserved` | Reservation created | — |
| `StockReleased` | Reservation released | Notify User if wishlist item back in stock |
| `StockConfirmed` | Reservation → order fulfilled | Record movement |
| `StockAdjusted` | Adjustment applied | — |
| `LowStockThresholdReached` | `available <= threshold` | Notify tenant admin (push + database) |

## Database Tables

### `inventory_locations`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `name` | varchar | — |
| `type` | enum(warehouse, store, virtual) | default `warehouse` |
| `branch_id` | bigint unsigned | nullable; soft ref (no FK) |
| `is_active` | tinyint unsigned | default `1` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id)`, `INDEX(tenant_id, is_active)`

---

### `inventory_balances`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `variant_id` | bigint unsigned | soft ref (no FK) |
| `location_id` | bigint unsigned | FK → inventory_locations, cascade |
| `on_hand` | integer | default `0` |
| `reserved` | integer | default `0` |
| `low_stock_threshold` | integer | nullable |

> `available` is a **derived accessor** (`getAvailableAttribute()` = `on_hand - reserved`) — it is **not** a stored column. There is no `available` column in the migration.
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Unique: `(tenant_id, variant_id, location_id)`. Indexes: `INDEX(tenant_id, variant_id)`

---

### `inventory_reservations`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `variant_id` | bigint unsigned | soft ref (no FK) |
| `location_id` | bigint unsigned | FK → inventory_locations, cascade |
| `referenceable_type` | varchar | — |
| `referenceable_id` | bigint unsigned | — |
| `quantity` | integer | — |
| `expires_at` | timestamp | nullable |
| `status` | enum(active, released, confirmed) | default `active` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id, variant_id)`, `INDEX(referenceable_type, referenceable_id)`, `INDEX(tenant_id, expires_at)`

---

### `inventory_movements`

Append-only audit log.

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `variant_id` | bigint unsigned | soft ref (no FK) |
| `location_id` | bigint unsigned | FK → inventory_locations, cascade |
| `type` | enum(in, out, transfer, adjustment) | default `in` |
| `quantity` | integer | — |
| `reason` | varchar | — |
| `reference_type` | varchar | nullable |
| `reference_id` | bigint unsigned | nullable |
| `created_by_id` | bigint unsigned | nullable (nullableMorphs) |
| `created_by_type` | varchar | nullable (nullableMorphs) |
| `created_at` | timestamp | useCurrent (append-only, no updated_at) |

Indexes: `INDEX(tenant_id, variant_id)`, `INDEX(reference_type, reference_id)`

---

### `inventory_adjustments`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `location_id` | bigint unsigned | FK → inventory_locations, cascade |
| `reason` | varchar | — |
| `notes` | text | nullable |
| `status` | enum(pending, applied) | default `pending` |
| `created_by_id` | bigint unsigned | nullable (nullableMorphs) |
| `created_by_type` | varchar | nullable (nullableMorphs) |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id)`

---

### `inventory_adjustment_items`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `adjustment_id` | bigint unsigned | FK → inventory_adjustments, cascade |
| `variant_id` | bigint unsigned | soft ref (no FK) |
| `quantity_before` | integer | default `0` |
| `quantity_change` | integer | default `0` |
| `quantity_after` | integer | default `0` |

Indexes: `INDEX(adjustment_id)`

---

## Dependencies

`Core`, `Tenant`, `Product`, `Area`, `Notification`

---

## Inventory — Business Feature Brief

### Problem & outcome

Overselling destroys marketplace trust; spreadsheets don't survive concurrency. Outcome: per-variant stock balances (optionally per branch), atomic reservations at checkout (`UPDATE ... WHERE available >= ?`), an append-only movement ledger, and vendor-scoped stock management.

### Primary actors & permissions

| Actor | Guard | Capabilities | Data scope |
|-------|-------|--------------|------------|
| Tenant Admin | `auth:tenant-api` | Stock levels, adjustments, transfers, thresholds | Own tenant |
| Vendor Admin | `auth:vendor-api` | Stock on own products (dual-scoped) | Own vendor + current tenant |
| Platform Admin | `auth:admin-api` | Cross-tenant oversight | All tenants |
| User | — | Sees derived availability only | — |

### Vendor-admin user stories (MVP)

- As a **vendor admin**, I want to set stock per variant in my active tenant workspace, so that my availability is accurate.
  - Acceptance: writes dual-scoped (`vendor_id` + active `tenant_id`); movement row written for every change (no silent set). Branch-grant (`can_stock`) is Phase 2, not MVP.
- As a **tenant admin**, I want low-stock alerts at per-variant thresholds, so that replenishment is proactive.
- As the **system**, I want reservation capture/release tied to order lifecycle, so that failed payments free stock automatically.
  - Acceptance: reservation at checkout initiation with TTL; capture on payment confirmation; release on TTL expiry/cancel — all atomic, race-tested.

### Marketplace-specific scenarios

- **Multi-vendor tenant** — stock rows keyed `(tenant, vendor, variant, branch?)`; a cross-vendor order reserves per vendor independently — partial reservation failure rejects only the failing lines.
- **Vendor on multiple tenants** — stock pools are per tenant workspace; no shared global pool in MVP (Phase 2 option: vendor master pool with per-tenant allocation).

### Notifications & audit

Low-stock and out-of-stock alerts to owner (vendor or tenant). Audit = the movement ledger itself: every delta carries type (sale, return, adjustment, transfer, reservation), actor, reference.

### KPIs / reports

Oversell incidents (target 0), stock-out days per SKU, reservation-expiry rate, shrinkage per adjustment reason.

### Risks & edge cases

Negative-stock manual adjustments (allow with reason code + audit, or block — decide); backorder mode interplay with reservations; ledger drift vs balance cache (nightly reconciliation `balance == SUM(movements)`).

### Open decisions

1. ~~Is branch-level stock MVP or Phase 2 (start tenant-level)?~~ **Resolved (Clarifications 2026-07-10):** tenant-level MVP; branch-level stock (`can_stock` grant) is Phase 2.
2. Backorder support in MVP?
3. Reservation TTL default (15 min?) and extension rules.

### Vendor surface enforcement (post-049 audit)

The vendor-api inventory routes mount `ResolveVendorTenantMiddleware`, which:

1. Reads the active tenant workspace from the `X-Tenant-ID` header (never the body).
2. Validates an `approved` `tenant_vendors` link for `(vendor_id, tenant_id)`.
3. Returns **404** (anti-enumeration) on missing / invalid / non-approved header, and merges `tenant_id` into the request on success.

The balance listing is dual-scoped by `vendorId` + `tenantId`. **Before this audit, Vendor balance listing spanned every tenant the vendor sold on** (Principle I leak — REQ-049-001). The vendor adjustment endpoint's ownership check now returns **404** (not 403) for variants the vendor does not own in the active tenant. Feature tests for the vendor tenant-scoping and the reservation engine were written this session but not executed.

## Tenancy Ownership (Feature 077)

Locations, balances, reservations, movements, and adjustments are `T`; adjustment items and translations are `P→T`.


## Retained physical obligations and reservation expiry

Order-attached reservation release now locks store → current Order through the
Order-owned fulfillment repository port → reservation, then rechecks the
polymorphic attachment before touching the balance. A retained partial parcel
handoff or immutable whole-order Shipped/Delivered receipt (test included) keeps
the ACTIVE reservation and reserved units unchanged, even after TTL expiry.
`release_blocked_at` retains the first blocked observation, and tiny-integer
`release_blocked_reason=1` identifies physical-obligation review. Repeated sweeps
are safe and emit no StockReleased event for the retained hold. Current display
status resets do not erase proof. Labels, packing only and cart-only references
are not handoff; their existing release path remains. Missing/changed ownership
fails closed rather than acquiring an Order lock after a reservation lock.

The additive235420 migration preserves reservation/balance producer rows and has
a working down(). No order, cash payment, refund or stock sale is invented by the
attention marker. Financial reconciliation must service an already dispatched
obligation explicitly; expiry is not proof that goods became available again.
