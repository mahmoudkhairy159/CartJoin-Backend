# API Contracts — Cart Module (Feature 019)

All routes under `api/user/v1`, guarded by `auth:user-api`. Tenant resolved
from `X-Tenant-Id` header (fallback `tenant_id` query). All responses use
`ApiResponseTrait`'s `{data, success, statusCode, message}` envelope.

## Endpoints

### 1. `GET /api/user/v1/cart` — view active cart

**Auth**: `Authorization: Bearer <user jwt>` + `X-Tenant-Id: <id>`

**Behavior**: resolves the buyer's active cart for the tenant
(`getOrCreateForUser`); runs `recalculate()` (refreshes all totals via
PriceResolver); eager-loads items + variant + product + image; orders items
`created_at desc`. If the cart is expired, items are deleted and an empty
cart is returned.

**200** body:
```json
{
  "data": {
    "id": 12,
    "tenant_id": 3,
    "user_id": 88,
    "currency": "USD",
    "expires_at": "2026-07-11T10:00:00Z",
    "items_count": 2,
    "subtotal": "120.00",
    "discount_total": "0.00",
    "tax_total": "18.00",
    "shipping_total": "0.00",
    "grand_total": "138.00",
    "coupon_code": null,
    "items": {
      "data": [
        {
          "id": 91,
          "variant_id": 552,
          "quantity": 2,
          "unit_price": "40.00",
          "unit_discount": "0.00",
          "tax_amount": "6.00",
          "line_total": "80.00",
          "is_available": true,
          "issues": [],
          "variant": { "id": 552, "sku": "RED-42", "price": "40.00", "is_active": true, "product": { "id": 21, "name": "Red Shoes", "is_active": true } }
        }
      ]
    }
  },
  "success": true,
  "statusCode": 200,
  "message": "Cart retrieved"
}
```

**422** — missing/invalid `X-Tenant-Id`.

---

### 2. `POST /api/user/v1/cart/items` — add a variant

**Body**: `{ "variant_id": 552, "quantity": 2 }`

**Behavior**: `getOrCreateForUser` → `addItem(cart, variantId, qty)`.
Existing line sums quantities (unique `(cart_id, variant_id)`). Soft stock
clamp via `InventoryServiceInterface::getBalance()` — clamps to available and
returns a `quantity_adjusted` notice; if Inventory port unresolvable, returns
`inventory_unchecked: true`. Always calls `recalculate()` after the line
change.

**201** (new line) / **200** (existing line summed):
```json
{
  "data": { "id": 91, "variant_id": 552, "quantity": 2, "unit_price": "40.00", "line_total": "80.00", "is_available": true, "issues": [], "variant": { /*…*/ } },
  "success": true,
  "statusCode": 201,
  "message": "Item added",
  "meta": { "quantity_adjusted": { "requested": 5, "applied": 2, "available": 2 } }
}
```
(`meta` omitted when no clamp occurred.)

**422** — invalid `variant_id` (not found), invalid `quantity`, missing
`X-Tenant-Id`.

---

### 3. `PUT /api/user/v1/cart/items/{item}` — update quantity

**Route-model binding**: `{item}` = `cart_items.id`, scoped to the buyer's
active cart + tenant (wrong owner → 404).

**Body**: `{ "quantity": 3 }`

**Behavior**: `updateItem(item, qty)`. `qty = 0` deletes the line (200,
`removed` message). Soft stock clamp as above. Calls `recalculate()`.

**200**: same item resource shape + optional `quantity_adjusted` meta.

**404** — item not in the buyer's cart.

**422** — invalid quantity (≤ 0 except the explicit 0-removes path is OK at
0; negative rejected).

---

### 4. `DELETE /api/user/v1/cart/items/{item}` — remove a line

**Behavior**: `removeItem(item)`. Calls `recalculate()`.

**200**: `{ "success": true, "statusCode": 200, "message": "Item removed" }`

**404** — item not in the buyer's cart.

---

### 5. `POST /api/user/v1/cart/coupon` — apply a coupon

**Body**: `{ "code": "SAVE10" }`

**Behavior**: resolves `CouponEligibilityInterface` lazily. When Coupon ships
a binding: validates the code (active, validity window, usage limits, min
order, product restrictions, first-order-only), stores `coupon_id`,
`coupon_code`, `coupon_discount`, calls `recalculate()`. **Until then**:
throws `FeatureUnavailableException` → 422 `coupon-unavailable`.

**200** — cart resource with updated totals.

**422** — invalid/expired/ineligible code, or `coupon-unavailable` (port not
bound).

---

### 6. `DELETE /api/user/v1/cart/coupon` — remove the coupon

**Behavior**: clears `coupon_id`, `coupon_code`, `coupon_discount`;
`recalculate()`. **Until the binding ships**: 422 `coupon-unavailable`.

**200** — cart resource.

---

### 7. `POST /api/user/v1/cart/shipping-estimate` — estimate shipping

**Body**: `{ "address": { "country": "AE", "region": "Dubai", "city": "Dubai", "postal_code": "00000" } }`

**Behavior**: resolves `ShippingEstimatorInterface` lazily. When Shipping
ships a binding: returns available methods + rates; `shipping-unavailable`
(200 with empty methods + a notice) when no zone matches. **Until then**:
422 `shipping-unavailable`.

**200** (with binding):
```json
{
  "data": [
    { "method": "Standard", "rate": "15.00", "eta": "3-5 days" },
    { "method": "Express",  "rate": "35.00", "eta": "1-2 days" }
  ],
  "success": true,
  "statusCode": 200,
  "message": "Shipping estimates"
}
```

**422** — `shipping-unavailable` (port not bound), or missing address fields.

---

## Port interfaces

### `Modules\Cart\App\Contracts\CartServiceInterface`

```php
public function getOrCreateForUser(int $userId, int $tenantId): Cart;
public function addItem(Cart $cart, int $variantId, int $qty = 1): mixed;
public function list(Cart $cart): Cart;
public function updateItem(CartItem $item, int $qty): CartItem;
public function removeItem(CartItem $item): bool;
public function applyCoupon(Cart $cart, string $code): Cart;
public function removeCoupon(Cart $cart): Cart;
public function estimateShipping(Cart $cart, array $address): array;
public function recalculate(Cart $cart): Cart;
public function validate(Cart $cart): CartValidationResult;
```

### `Modules\Cart\App\Contracts\CouponEligibilityInterface` (lazy port)

```php
public function findValidByCode(int $tenantId, string $code): ?object; // Coupon when module ships
public function computeDiscount(Cart $cart): string; // decimal string amount
```

### `Modules\Cart\App\Contracts\ShippingEstimatorInterface` (lazy port)

```php
/**
 * @return array<int, array{method: string, rate: string, eta: ?string}>
 */
public function estimate(Cart $cart, array $address): array;
```

---

## Resource shapes

### `CartItemResource`

```json
{
  "id": 91,
  "variant_id": 552,
  "quantity": 2,
  "unit_price": "40.00",
  "unit_discount": "0.00",
  "tax_amount": "6.00",
  "line_total": "80.00",
  "is_available": true,
  "issues": [],
  "variant": { /* whenLoaded: id, sku, price, is_active, product{…}, image{…} */ }
}
```

### `CartResource`

```json
{
  "id": 12,
  "tenant_id": 3,
  "user_id": 88,
  "currency": "USD",
  "expires_at": "2026-07-11T10:00:00Z",
  "items_count": 2,                      // whenCounted('items')
  "subtotal": "120.00",
  "discount_total": "0.00",
  "tax_total": "18.00",
  "shipping_total": "0.00",
  "grand_total": "138.00",
  "coupon_code": null,
  "items": { "data": [ /* CartItemResource[] */ ] }
}
```

### `ShippingEstimateResource`

Collection of `{ method, rate, eta }` (returned directly as the `data`
array, no envelope-wrapping per-item resource needed in MVP).

---

## Error matrix

| Condition | Status | Message key |
|---|---|---|
| Missing/invalid `X-Tenant-Id` | 422 | `cart::app.cart.tenant-missing` |
| Cart item not in buyer's cart | 404 | `cart::app.cart-item.not-found` |
| Variant not found (add) | 422 | `cart::app.cart-item.variant-not-found` |
| Invalid quantity | 422 | (form request rule message) |
| Stock clamp (not an error) | 200 | `cart::app.cart-item.quantity-adjusted` (+ meta) |
| Coupon port unbound | 422 | `cart::app.cart.coupon-unavailable` |
| Shipping port unbound | 422 | `cart::app.cart.shipping-unavailable` |
| Generic service exception | 500 | `basemodule::app.something-went-wrong` |
