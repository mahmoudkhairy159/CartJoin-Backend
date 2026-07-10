# Data Model: Wishlist Module Audit

No schema changes. This audit is a logic-layer fix; the entities below are
documented as-is (already implemented) to record the fields the new checks
depend on.

## Entities

### Wishlist (`wishlists` table — unchanged)

| Field | Type | Notes |
|---|---|---|
| `id` | bigint unsigned PK | — |
| `tenant_id` | bigint unsigned, FK → `tenants`, cascade | Resolved tenant context this wishlist belongs to |
| `user_id` | bigint unsigned, FK → `users`, cascade | Owning buyer |
| `created_at` / `updated_at` | timestamp | — |

**Uniqueness**: `(tenant_id, user_id)` — one wishlist per buyer per tenant.

### WishlistItem (`wishlist_items` table — unchanged)

| Field | Type | Notes |
|---|---|---|
| `id` | bigint unsigned PK | — |
| `wishlist_id` | bigint unsigned, FK → `wishlists`, cascade | — |
| `tenant_id` | bigint unsigned, FK → `tenants`, cascade | Denormalized copy of the parent wishlist's tenant |
| `variant_id` | bigint unsigned, **no FK** (intentional soft reference) | References `product_variants.id`; survives hard-deletion of the variant |
| `added_at` | timestamp, `useCurrent()` | Sole timestamp (model has `$timestamps = false`) |

**Uniqueness**: `(wishlist_id, variant_id)` — no duplicate variants per wishlist.

### Relevant fields on upstream entities (read-only from Wishlist's perspective)

| Entity | Field | Used by |
|---|---|---|
| `Modules\Product\App\Models\Product` | `tenant_id` | REQ-044-002's new cross-tenant check, via `WishlistItem::variant->product->tenant_id` |
| `Modules\Product\App\Models\ProductVariant` | `is_active` | Already used by `isAvailable()` |
| `Modules\Product\App\Models\Product` | `is_active` | Already used by `isAvailable()` |

## New Validation Rule (logic-only, no schema change)

**Rule**: `WishlistItem.tenant_id` MUST equal `WishlistItem.variant.product.tenant_id`.

- **Enforced at write time**: `WishlistService::addItem()` — before inserting a
  new item, load `ProductVariant::with('product')->find($variantId)` and
  compare `variant->product->tenant_id` to `$wishlist->tenant_id`; throw
  `WishlistItemNotFoundException` (→ controller maps to 404) if they don't
  match or the variant/product doesn't exist.
- **Enforced at read time**: `WishlistItem::isAvailable()` — extend the
  existing boolean chain with
  `&& $this->variant->product->tenant_id === $this->tenant_id`.

No new column, index, or migration is introduced by this rule — it is a
comparison between two already-existing columns reached via an existing
Eloquent relation chain.

## State / Lifecycle

No new states. Existing item lifecycle (`created → soft-kept-if-unavailable →
removed (delete) → moved-to-cart (delete after cart insert)`) is unchanged;
`isAvailable()`'s output now also depends on the new tenant-match rule in
addition to the existing `is_active` flags.
