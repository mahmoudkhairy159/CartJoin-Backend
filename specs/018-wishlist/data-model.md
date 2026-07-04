# Data Model — Wishlist Module (018)

**Date**: 2026-07-04

This feature adds **no new tables and no migrations**. The existing
`wishlists` and `wishlist_items` tables already match the spec. This document
records the verified schema, the model layer, relationships, validation, and
the computed availability predicate.

---

## Entities

### `Wishlist` (table: `wishlists`)

One saved-products list per `(tenant, user)`.

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned PK | |
| `tenant_id` | bigint unsigned FK → `tenants`, cascade | resolved from `X-Tenant-Id`, never body |
| `user_id` | bigint unsigned FK → `users`, cascade | from `auth:user-api` |
| `created_at` | timestamp | |
| `updated_at` | timestamp | |

**Constraints**: `UNIQUE(tenant_id, user_id)` · `INDEX(tenant_id, user_id)`

**Uniqueness rule**: One row per `(tenant_id, user_id)`. A buyer on a second
tenant gets a separate row.

**Model**: `Modules\Wishlist\App\Models\Wishlist`
- `Filterable` + `HasFactory` (existing).
- `modelFilter()` → `WishlistFilter`.
- Relations: `tenant()`, `user()`, `items(): HasMany → WishlistItem`.
- Resolution: `firstOrCreate(['tenant_id', 'user_id'])` in the service.

### `WishlistItem` (table: `wishlist_items`)

A saved product variant within a wishlist.

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned PK | |
| `wishlist_id` | bigint unsigned FK → `wishlists`, cascade | |
| `tenant_id` | bigint unsigned FK → `tenants`, cascade | denormalized for tenant-scoped queries |
| `variant_id` | bigint unsigned | **soft ref — NO foreign key** (deleted variants survive) |
| `added_at` | timestamp | `useCurrent()`; `updated_at` is NOT present |

**Constraints**: `UNIQUE(wishlist_id, variant_id)` · `INDEX(tenant_id, variant_id)`

**Uniqueness rule**: A variant appears at most once per wishlist. Re-adding is
idempotent → 200 (not 422).

**Model**: `Modules\Wishlist\App\Models\WishlistItem` (existing, to be extended)
- `public $timestamps = false;` + `CREATED_AT = 'added_at'` (existing — keep).
- `modelFilter()` → `WishlistItemFilter` (**new**).
- Relations: `wishlist()`, `tenant()`, **new** `variant(): BelongsTo → ProductVariant`
  (soft ref — `belongsTo(ProductVariant::class, 'variant_id')`; will resolve to
  `null` for hard-deleted variants).
- **New computed method**: `isAvailable(): bool` — `variant && variant.is_active
  && variant.product && variant.product.is_active`. Eager-loads
  `variant.product` at query time so this doesn't N+1.

---

## Relationships (ERD)

```
tenants 1───∞ wishlists ∞───1 users
                 │
                 │ 1
                 │
                 ∞
            wishlist_items
                 │  ∞
                 │  (soft ref, no FK)
                 1
            product_variants ∞───1 products
```

- `Wishlist` belongs to `Tenant` and `User`; has many `WishlistItem`.
- `WishlistItem` belongs to `Wishlist`, `Tenant`, and softly to
  `ProductVariant` (no FK → deleted variants yield `null` → badged unavailable).
- `ProductVariant` is owned by `Product` (1 variant → 1 product). Availability
  requires both to be active.

---

## State / Lifecycle

There is **no status enum** on Wishlist or WishlistItem (research R8). The only
meaningful state is the **computed availability** of an item:

```
WishlistItem.isAvailable() ∈ {true, false}

true  → variant exists AND variant.is_active AND product exists AND product.is_active
false → otherwise (variant deleted, deactivated, or product inactive)
```

- `false` items are kept (never auto-deleted), badged in the resource, and
  rejected on move-to-cart.

---

## Validation Rules (Form Requests)

### `StoreWishlistItemRequest` (`POST /wishlist/items`)

| Field | Rule |
|---|---|
| `variant_id` | `required \| integer \| exists:product_variants,id` |

Note: existence is validated against the global `product_variants` table
(tenant scoping is enforced in the service before insert). The tenant-active
check is a service-layer concern, not a form-request rule.

### Move-to-cart (`POST /wishlist/items/{variantId}/move-to-cart`)

No body. `variantId` is a route param; ownership + existence + availability are
validated in the service. Quantity is fixed at 1 (spec clarification).

---

## Configuration

`Modules/Wishlist/config/config.php` (replaced):

```php
return [
    'name' => 'Wishlist',
    'max_items' => env('WISHLIST_MAX_ITEMS', 200),
];
```

Read in the service as `config('wishlist.max_items', 200)`.

---

## FlashSale fix (piggyback — no schema impact)

Relocate `Modules/FlashSale/App/Listener/BustFlashSaleEndedCache.php` (empty,
wrong singular dir) to `Modules/FlashSale/App/Listeners/BustFlashSaleEndedCache.php`
(plural, correct) and implement the body. No table changes.

---

## Cart port (data shape only — impl out of scope)

`Modules\Cart\App\Contracts\CartServiceInterface` is introduced as an
abstraction. Its data contract:

- `getOrCreateForUser(int $userId, int $tenantId): Modules\Cart\App\Models\Cart`
- `addItem(Cart $cart, int $variantId, int $qty = 1): mixed` (returns the added
  cart-item model; typed `mixed` because `CartItem` model doesn't exist yet).

No `carts` / `cart_items` migrations are added by this feature.
