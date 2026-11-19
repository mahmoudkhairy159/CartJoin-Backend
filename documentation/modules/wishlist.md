# Wishlist Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Implemented (User guard — list, add, remove, move-to-cart). See the [Module Status Matrix](../README.md#module-status-matrix).

**Namespace**: `Modules\Wishlist`
**Guard**: `auth:user-api` (User)
**Route file**: `user-api.php`
**Priority**: P1 — shopping phase

## Responsibility

Manages each authenticated User's saved-products list within a tenant.
One wishlist exists per `(tenant_id, user_id)` pair. Users can add/remove
product variants, view their wishlist across sessions, and move items directly
to their cart. Out-of-stock notifications are triggered via the inventory
low-stock hook.

If the store pauses new purchases, move-to-cart returns HTTP 422 with
`errors.code = new_purchases_unavailable`. The item remains in the wishlist,
where it can still be viewed or removed.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `Wishlist` | `wishlists` | `tenant_id`, `user_id` |
| `WishlistItem` | `wishlist_items` | `wishlist_id`, `tenant_id`, `variant_id`, `added_at` |

## Services & Contracts

| Interface | Implementation |
|---|---|
| `WishlistServiceInterface` | `WishlistService` |

### Repositories

| Repository | Base |
|---|---|
| `WishlistRepository` | `CustomBaseRepository` |
| `WishlistItemRepository` | `CustomBaseRepository` |

### Key Service Methods
- `getOrCreateForUser(int $userId, int $tenantId): Wishlist` — upsert the wishlist record
- `addItem(Wishlist $wishlist, int $variantId): array{0: WishlistItem, 1: bool}` — idempotent add (201 on first, 200 on re-add); returns `[item, wasCreated]`; enforces `config('wishlist.max_items', 200)` cap transactionally
- `removeItem(Wishlist $wishlist, int $variantId): bool`
- `moveToCart(Wishlist $wishlist, int $variantId): bool` — cart resolved internally via `CartServiceInterface`, never passed in
- `list(Wishlist $wishlist): Wishlist` — eager-loads `items.variant.product`, `items.variant.image`, `items_count`

## API Endpoints (implemented — User guard)

All endpoints require `auth:user-api` and `X-Tenant-Id` header (or `tenant_id` query param). Missing tenant context returns 422.

```
GET     /api/user/v1/wishlist                      User's wishlist with items (200)
POST    /api/user/v1/wishlist/items                { variant_id } (201 new, 200 existing)
DELETE  /api/user/v1/wishlist/items/{variantId}    Remove item (200)
POST    /api/user/v1/wishlist/items/{variantId}/move-to-cart  Move to cart (200)
```

Cross-tenant variant access returns **404** (Constitution Principle I).

## Filters

| Filter | Model |
|---|---|
| `WishlistFilter` | `Wishlist` |
| `WishlistItemFilter` | `WishlistItem` |

## Exceptions

| Exception | Extends | Purpose |
|---|---|---|
| `WishlistItemNotFoundException` | `RuntimeException` | Typed 404 for missing items or cross-tenant variant access |

## API Resources

| Resource | Purpose |
|---|---|
| `WishlistResource` | Wishlist detail (with items) |
| `WishlistItemResource` | Item detail (includes `is_available` badge) |
| `WishlistCollection` | Wishlist collection |

## Config

`config/wishlist.php` — `max_items` (env `WISHLIST_MAX_ITEMS`, default 200). No `acl.php` / `tenant_acl.php` / `vendor_acl.php` — no admin/tenant/vendor surface exists by design.

## Business Rules

- One wishlist record per `(tenant_id, user_id)` — `UNIQUE(tenant_id, user_id)` on `wishlists`
- `UNIQUE(wishlist_id, variant_id)` on `wishlist_items` — no duplicate variants
- Adding an item that already exists returns 200 (idempotent, not 422)
- **Tenant-match rule (Principle I):** A saved variant's `tenant_id` and its product's `tenant_id` must both equal the wishlist's tenant. At add-time, a mismatch throws `WishlistItemNotFoundException` → 404. At read-time, the item is still listed with `is_available: false` and blocked from move-to-cart (422 "unavailable").
- Item cap: `config('wishlist.max_items', 200)`, enforced transactionally inside `addItem()` (resolves Open decision #2 below)
- **Availability (`WishlistItem::isAvailable()`)**: the variant exists and `variant.is_active`, its product exists and `products.status === ProductStatus::ACTIVE`, and both tenant ids match the item's tenant. Note there is **no `products.is_active` column** — product activeness is the `status` enum; reading `is_active` on a product yields `null` and would make every item unavailable
- Moving to cart validates availability as above, then delegates to `CartServiceInterface` (stock and cart-expiry rules are Cart's); the cart insert and the wishlist-item delete run in one `DB::transaction`
- Wishlist items are soft-kept even when the variant goes out of stock (shown with badge)
- `wishlist_items` uses `$timestamps = false` with `const CREATED_AT = 'added_at'` — no `updated_at` column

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

`Core`, `Tenant`, `User`, `Product`, `Cart` (via `CartServiceInterface` — lazy port, only move-to-cart needs it). Notification is unused today.

## Admin / Tenant / Vendor surface

No Admin, Tenant, or Vendor controllers, routes, or ACL files exist. Aggregate wishlist-count reporting is **Phase 2** per the feature brief — this is by design, not a gap.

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

1. Are back-in-stock notifications part of Wishlist or the Notification module's topic system? *(still open)*
2. ~~MVP cap on wishlist size?~~ **Resolved:** `config('wishlist.max_items')`, default 200, env `WISHLIST_MAX_ITEMS`, enforced transactionally in `addItem()`.

### Tests

Feature tests written (`WishlistControllerTest`, `WishlistTenantIsolationTest`) but not executed this session. Tests cover: 401 auth matrix, 422 tenant-missing on all actions, validation, idempotent add (201/200), cross-tenant isolation (404), legacy cross-tenant item display (`is_available: false`), move-to-cart blocking (422), and product-reassignment mismatch detection.

## Tenancy Ownership (Feature 077)

Wishlists and wishlist items are `T`; request/query tenant identifiers are not accepted.
