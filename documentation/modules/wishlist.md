# Wishlist Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Scaffolded — module folder exists; routes/controllers are stubs. See the [Module Status Matrix](../README.md#module-status-matrix).

**Namespace**: `Modules\Wishlist`
**Guard**: `auth:user-api` (User)
**Route file**: `user-api.php`
**Priority**: P1 — build at the start of the shopping phase

## Responsibility

Manages each authenticated User's saved-products list within a tenant.
One wishlist exists per `(tenant_id, user_id)` pair. Users can add/remove
product variants, view their wishlist across sessions, and move items directly
to their cart. Out-of-stock notifications are triggered via the inventory
low-stock hook.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `Wishlist` | `wishlists` | `tenant_id`, `user_id` |
| `WishlistItem` | `wishlist_items` | `wishlist_id`, `tenant_id`, `variant_id`, `added_at` |

## Services & Contracts

| Interface | Implementation |
|---|---|
| `WishlistServiceInterface` | `WishlistService` |

### Key Service Methods
- `getOrCreate(int $userId, int $tenantId): Wishlist` — upsert the wishlist record
- `addItem(Wishlist $wishlist, int $variantId): WishlistItem`
- `removeItem(Wishlist $wishlist, int $variantId): bool`
- `moveToCart(Wishlist $wishlist, int $variantId, Cart $cart): CartItem`
- `list(Wishlist $wishlist): Collection` — items with variant + product eager loaded

## API Endpoints (planned)

```
GET     /api/user/v1/wishlist                      User's wishlist with items
POST    /api/user/v1/wishlist/items                { variant_id }
DELETE  /api/user/v1/wishlist/items/{variantId}
POST    /api/user/v1/wishlist/items/{variantId}/move-to-cart
```

## Business Rules

- One wishlist record per `(tenant_id, user_id)` — `UNIQUE(tenant_id, user_id)` on `wishlists`
- `UNIQUE(wishlist_id, variant_id)` on `wishlist_items` — no duplicate variants
- Adding an item that already exists returns 200 (idempotent, not 422)
- Moving to cart validates: variant is active, variant is in stock, cart is not expired
- Wishlist items are soft-kept even when the variant goes out of stock (shown with badge)

## Database Tables

### `wishlists`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `user_id` | bigint unsigned | FK → users, cascade |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Unique: `(tenant_id, user_id)`. Indexes: `INDEX(tenant_id, user_id)`

---

### `wishlist_items`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `wishlist_id` | bigint unsigned | FK → wishlists, cascade |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `variant_id` | bigint unsigned | soft ref (no FK) |
| `added_at` | timestamp | useCurrent (no updated_at) |

Unique: `(wishlist_id, variant_id)`. Indexes: `INDEX(tenant_id, variant_id)`

---

## Dependencies

`Core`, `Tenant`, `User`, `Product`, `Notification`

---

## Wishlist — Business Feature Brief

### Problem & outcome

Buyers lose track of products across sessions/devices, and tenants lose the demand signal. Outcome: one persistent wishlist per `(tenant, user)` with idempotent add/remove, move-to-cart, and (Phase 2) back-in-stock nudges — plus wishlist counts as merchandising signal.

### Primary actors & permissions

| Actor | Guard | Capabilities | Data scope |
|-------|-------|--------------|------------|
| User | `auth:user-api` | Own wishlist CRUD, move-to-cart | Own `(tenant, user)` wishlist |
| Tenant Admin | `auth:tenant-api` | Aggregate wishlist counts per product (Phase 2 report) | Own tenant |
| Vendor Admin | `auth:vendor-api` | Aggregate counts on own products (Phase 2) | Own vendor + current tenant |
| Guest | public | None in MVP (local-storage wishlist merges on login — Phase 2) | — |

### User stories (MVP)

- As a **buyer**, I want my wishlist to survive login sessions and devices, so that saved items are never lost.
  - Acceptance: `UNIQUE(tenant_id, user_id)` upsert; re-adding an item is 200-idempotent; another user's wishlist → **404**.
- As a **buyer**, I want move-to-cart to validate stock and price at that moment, so that stale items don't corrupt my cart.
  - Acceptance: inactive/deleted variants shown with an "unavailable" badge and excluded from move-to-cart.

### User stories (Phase 2+)

Back-in-stock notification opt-in per item; price-drop alerts; guest wishlist merge on login; shared/public wishlists.

### Marketplace-specific scenarios

- **Multi-vendor tenant** — wishlist items may span vendors; vendor suspension marks that vendor's items unavailable (kept, badged).
- **Vendor on multiple tenants** — wishlists are strictly per tenant; the same user has independent lists on each storefront.

### Notifications & audit

Phase 2: back-in-stock (triggered by Inventory events, throttled per user/day). No audit needs beyond standard timestamps.

### KPIs / reports

Wishlist→cart conversion, most-wishlisted products (tenant + vendor views), unavailable-item ratio.

### Risks & edge cases

Variant hard-deleted (soft ref survives — render "no longer available"); wishlist spam growth (cap items per wishlist, e.g. 200); N+1 on list rendering (eager-load variant+product+media in one query).

### Open decisions

1. Are back-in-stock notifications part of Wishlist or the Notification module's topic system?
2. MVP cap on wishlist size?
