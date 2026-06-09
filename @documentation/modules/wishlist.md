# Wishlist Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\Wishlist`
**Guard**: `auth:api` (customer)
**Route file**: `api.php`
**Priority**: P1 — build at the start of the shopping phase

## Responsibility

Manages each authenticated customer's saved-products list within a tenant.
One wishlist exists per `(tenant_id, user_id)` pair. Customers can add/remove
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
GET     /api/wishlist                         customer's wishlist with items
POST    /api/wishlist/items                   { variant_id }
DELETE  /api/wishlist/items/{variantId}
POST    /api/wishlist/items/{variantId}/move-to-cart
```

## Business Rules

- One wishlist record per `(tenant_id, user_id)` — `UNIQUE(tenant_id, user_id)` on `wishlists`
- `UNIQUE(wishlist_id, variant_id)` on `wishlist_items` — no duplicate variants
- Adding an item that already exists returns 200 (idempotent, not 422)
- Moving to cart validates: variant is active, variant is in stock, cart is not expired
- Wishlist items are soft-kept even when the variant goes out of stock (shown with badge)

## Database Notes

- `UNIQUE(tenant_id, user_id)` on `wishlists`
- `UNIQUE(wishlist_id, variant_id)` on `wishlist_items`
- Index: `INDEX(tenant_id, variant_id)` on `wishlist_items` (for low-stock notifications)

## Dependencies

`Core`, `Tenant`, `User`, `Product`, `Notification`
