# API Contracts — Wishlist Module (018)

**Date**: 2026-07-04

All endpoints are on the **user-api** surface, under prefix `api/user/v1`,
guarded by `auth:user-api`. Tenant context is resolved from the
**`X-Tenant-Id` header** (fallback: `tenant_id` query param) — `tenant_id` is
never accepted in the JSON body.

Responses use the platform envelope via `ApiResponseTrait`:
`{ data, success, statusCode, message }`. Validation failures return 422 with
`{ errors, message, statusCode:422 }`.

---

## HTTP Endpoints

### 1. List wishlist (with items)

`GET /api/user/v1/wishlist`

Resolves (or creates) the buyer's wishlist for the resolved tenant and returns
it with items eager-loaded (variant → product → media) and an `is_available`
flag per item.

**Headers**: `Authorization: Bearer <userJWT>`, `X-Tenant-Id: <tenantId>`

**Query**: `per_page` (optional, default 15 — paginates items)

**200** — `data: WishlistResource`
```json
{
  "data": {
    "id": 12,
    "tenant_id": 7,
    "user_id": 42,
    "items_count": 3,
    "items": [
      {
        "id": 91,
        "variant_id": 552,
        "added_at": "2026-07-04T10:00:00Z",
        "is_available": true,
        "variant": { "id": 552, "sku": "T-RED-M", "price": "19.99", "is_active": true, "product": { "...": "..." } }
      }
    ]
  },
  "success": true,
  "statusCode": 200,
  "message": ""
}
```

Items where the variant was deleted/inactive carry `"is_available": false` and a
`null` (or minimal) `variant` object; they are still returned (kept + badged).

---

### 2. Add item (idempotent)

`POST /api/user/v1/wishlist/items`

**Body**:
```json
{ "variant_id": 552 }
```

**Behavior**:
- Resolves/creates the buyer's wishlist for the resolved tenant.
- If the `(wishlist, variant)` row already exists → **200** (idempotent), no new row.
- Else, enforces the cap (default 200) → rejects with 422 if at/over cap; otherwise inserts and returns **201**.

**201 / 200** — `data: WishlistItemResource`
```json
{
  "data": { "id": 92, "variant_id": 552, "added_at": "...", "is_available": true },
  "success": true,
  "statusCode": 201,
  "message": "Item added to wishlist."
}
```

**422** (cap) — `message: "Wishlist item limit reached."`
**422** (validation) — `variant_id` missing or not a valid `product_variants.id`.

---

### 3. Remove item

`DELETE /api/user/v1/wishlist/items/{variantId}`

Removes the saved variant from the buyer's wishlist (resolved tenant). Path
param is the `variant_id`, not the `wishlist_items.id` (matches the doc).

**200**
```json
{ "data": null, "success": true, "statusCode": 200, "message": "Item removed from wishlist." }
```

**404** — variant is not in the buyer's wishlist (or belongs to another
tenant/owner → still 404 per Principle I).

---

### 4. Move item to cart

`POST /api/user/v1/wishlist/items/{variantId}/move-to-cart`

Validates the variant is in the buyer's wishlist and is **available** (exists +
active + product active), then calls `CartServiceInterface::addItem(cart, variantId, qty: 1)`.
On success the item is **removed from the wishlist**.

**Headers**: `Authorization`, `X-Tenant-Id`

**200**
```json
{ "data": null, "success": true, "statusCode": 200, "message": "Item moved to cart." }
```

**404** — variant not in wishlist.
**422** — variant unavailable (deleted/inactive/product inactive).
**422** — Cart port reports failure (e.g., cart expired) — the item stays in the
wishlist; `message` is forwarded from the Cart layer.

> Quantity is always **1** (spec clarification). No body fields.

---

## Cart Port Interface (consumed; impl out of scope)

`Modules\Cart\App\Contracts\CartServiceInterface` — owned by the Cart module,
consumed by `WishlistService` via constructor injection.

```php
namespace Modules\Cart\App\Contracts;

use Modules\Cart\App\Models\Cart;

interface CartServiceInterface
{
    /**
     * Resolve (or create) the buyer's cart for the given tenant.
     */
    public function getOrCreateForUser(int $userId, int $tenantId): Cart;

    /**
     * Add a variant to the cart. Returns the added cart-item model
     * (mixed until the Cart module ships a CartItem model).
     */
    public function addItem(Cart $cart, int $variantId, int $qty = 1): mixed;
}
```

**Binding**: registered in `CartServiceProvider` by the Cart module **when it
is implemented**. Until then, Wishlist depends on the interface only; calling
move-to-cart before a binding exists will throw a container resolution error
(expected — Cart is explicitly out of scope for this feature).

---

## Resource shapes

### `WishlistItemResource`
```json
{
  "id": 92,
  "variant_id": 552,
  "added_at": "2026-07-04T10:00:00Z",
  "is_available": true,
  "variant": { /* ProductVariant + product + media when loaded, else null */ }
}
```

### `WishlistResource`
```json
{
  "id": 12,
  "tenant_id": 7,
  "user_id": 42,
  "items_count": 3,
  "items": [ /* WishlistItemResource[] */ ]
}
```

---

## Error semantics (cross-cutting)

| Condition | Status | Notes |
|---|---|---|
| Unauthenticated | 401 | guard middleware |
| Missing/invalid `X-Tenant-Id` | 422 | resolved-tenant validation |
| Wishlist belongs to another tenant/user | **404** | Principle I — no existence leak |
| Validation failure | 422 | `{errors, message, statusCode}` |
| At/over item cap on add | 422 | message: limit reached |
| Variant unavailable on move | 422 | message: unavailable |
