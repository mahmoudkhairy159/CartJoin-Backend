# Wishlist Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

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

## API Endpoints

```
GET     /api/user/wishlist                         User's wishlist with items
POST    /api/user/wishlist/items                   { variant_id }
DELETE  /api/user/wishlist/items/{variantId}
POST    /api/user/wishlist/items/{variantId}/move-to-cart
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
