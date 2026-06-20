# Inventory Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\Inventory`
**Guards**: `auth:admin`, `auth:tenant-admin`, `auth:vendor`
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
| `InventoryLocation` | `inventory_locations` | `tenant_id`, `name`, `type` (warehouse\|store\|virtual), `branch_id`, `is_active` |
| `InventoryBalance` | `inventory_balances` | `tenant_id`, `variant_id`, `location_id`, `on_hand`, `reserved`, `low_stock_threshold` |
| `InventoryReservation` | `inventory_reservations` | `tenant_id`, `variant_id`, `location_id`, `referenceable_type`, `referenceable_id`, `quantity`, `expires_at`, `status` (active\|released\|confirmed) |
| `InventoryMovement` | `inventory_movements` | `tenant_id`, `variant_id`, `location_id`, `type` (in\|out\|transfer\|adjustment), `quantity`, `reason`, `reference_type`, `reference_id`, `created_by_id`, `created_by_type` |
| `InventoryAdjustment` | `inventory_adjustments` | `tenant_id`, `location_id`, `reason`, `notes`, `status` (pending\|applied), `created_by_id`, `created_by_type` |
| `InventoryAdjustmentItem` | `inventory_adjustment_items` | `adjustment_id`, `variant_id`, `quantity_before`, `quantity_change`, `quantity_after` |

> `available = on_hand - reserved` — computed field, not stored.

## Services & Contracts

| Interface | Implementation |
|---|---|
| `InventoryServiceInterface` | `InventoryService` |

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

| Type | Trigger | on_hand change |
|---|---|---|
| `in` | Stock received (purchase order / import) | +qty |
| `out` | Order fulfilled (reservation confirmed) | -qty |
| `adjustment_in` | Manual adjustment positive | +qty |
| `adjustment_out` | Manual adjustment negative | -qty |
| `return` | Refund processed, item returned | +qty |
| `transfer_in` | Stock transferred from another location | +qty |
| `transfer_out` | Stock transferred to another location | -qty |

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

## Scheduled Jobs

| Job | Schedule | Purpose |
|---|---|---|
| `ReleaseExpiredReservationsJob` | Every minute | Find `expires_at <= NOW()`, release and decrement `reserved` |

## Domain Events

| Event | Fired When | Listener Action |
|---|---|---|
| `StockReserved` | Reservation created | — |
| `StockReleased` | Reservation released | Notify customer if wishlist item back in stock |
| `StockConfirmed` | Reservation → order fulfilled | Record movement |
| `StockAdjusted` | Adjustment applied | — |
| `LowStockThresholdReached` | `available <= threshold` | Notify tenant admin (push + database) |

## Database Notes

- `UNIQUE(tenant_id, variant_id, location_id)` on `inventory_balances`
- Index: `INDEX(tenant_id, variant_id)` on balances and reservations
- Index: `INDEX(tenant_id, expires_at)` on reservations (for expiry job)
- Index: `INDEX(tenant_id, variant_id, created_at)` on movements (audit queries)

## Dependencies

`Core`, `Tenant`, `Product`, `Area`, `Notification`
