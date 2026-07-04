# Quickstart — Cart Module (Feature 019)

> Runnable validation scenarios. Each scenario is independently executable
> and states its prerequisite. Scenarios mirror `contracts/api-contracts.md`.

## Prerequisites

- `composer install`, `php artisan key:generate`, `php artisan migrate --graceful`, `php artisan db:seed`.
- A seeded `Tenant` (id known, e.g. `1`), a `User` with a JWT for the
  `user-api` guard, a `ProductVariant` (active, `is_active = 1`, with a
  parent `Product` that is also active), and a `Currency` row.
- Pricing, Product, Inventory, and Currency modules enabled (Pricing and
  Inventory are implemented; their bindings resolve).
- A HTTP client set `Authorization: Bearer <user jwt>` and
  `X-Tenant-Id: <tenant id>` on every request.

```bash
export TENANT=1
export TOKEN="<user-api jwt>"
export VARIANT=552   # an active variant id from your seed
export BASE="http://localhost:8000/api/user/v1"
```

---

## Scenario 1 — empty cart is auto-created on first read

```bash
curl -s "$BASE/cart" -H "Authorization: Bearer $TOKEN" -H "X-Tenant-Id: $TENANT"
```

**Expected**: `200`, `data.items.data === []`, `data.items_count === 0`,
`data.subtotal === "0.00"`, `data.grand_total === "0.00"`, and
`data.expires_at` is roughly 7 days ahead.

---

## Scenario 2 — add a variant; line priced server-side

```bash
curl -s -X POST "$BASE/cart/items" \
  -H "Authorization: Bearer $TOKEN" -H "X-Tenant-Id: $TENANT" \
  -H "Content-Type: application/json" \
  -d "{\"variant_id\": $VARIANT, \"quantity\": 2}"
```

**Expected**: `201`, `data.variant_id === $VARIANT`, `data.quantity === 2`,
`data.unit_price` matches the variant's server-resolved price (NOT the
client-submitted price), `data.line_total === unit_price × 2` (decimal, 2dp).

---

## Scenario 3 — re-add sums quantity (no duplicate)

Repeat Scenario 2's POST with `quantity: 1`.

**Expected**: `200` (not 201), `data.quantity === 3`, and a subsequent
`GET /cart` shows exactly **one** line for `$VARIANT`.

---

## Scenario 4 — update quantity; qty = 0 removes

```bash
ITEM=<id from scenario 2>
curl -s -X PUT "$BASE/cart/items/$ITEM" \
  -H "Authorization: Bearer $TOKEN" -H "X-Tenant-Id: $TENANT" \
  -H "Content-Type: application/json" -d '{"quantity": 5}'
```
**Expected**: `200`, `data.quantity === 5`, cart totals reflect the new qty.

Then:
```bash
curl -s -X PUT "$BASE/cart/items/$ITEM" \
  -H "Authorization: Bearer $TOKEN" -H "X-Tenant-Id: $TENANT" \
  -H "Content-Type: application/json" -d '{"quantity": 0}'
```
**Expected**: `200`, message `removed`; a follow-up `GET /cart` shows the
line gone.

---

## Scenario 5 — wrong-owner item → 404

Using a second user's token, attempt `DELETE /cart/items/$ITEM` (where
`$ITEM` belongs to the first user).

**Expected**: `404`, not 403.

---

## Scenario 6 — soft stock clamp

With `WISHLIST_MAX_ITEMS` n/a; here set the variant's
`inventory_balances.available_quantity = 2` (via tinker or a seed), then:

```bash
curl -s -X POST "$BASE/cart/items" \
  -H "Authorization: Bearer $TOKEN" -H "X-Tenant-Id: $TENANT" \
  -H "Content-Type: application/json" \
  -d "{\"variant_id\": $VARIANT, \"quantity\": 10}"
```

**Expected**: `201`, `data.quantity === 2`, response includes
`meta.quantity_adjusted = { requested: 10, applied: 2, available: 2 }`,
status **200/201, not 422**.

---

## Scenario 7 — unavailable variant flagged

Deactivate the variant (`is_active = 0`) or delete it, then `GET /cart`.

**Expected**: `200`, the line has `is_available: false` and a matching
`issues` entry (`variant-inactive` or `variant-deleted`); the line is NOT
silently removed.

---

## Scenario 8 — coupon endpoint without the Coupon binding

```bash
curl -s -X POST "$BASE/cart/coupon" \
  -H "Authorization: Bearer $TOKEN" -H "X-Tenant-Id: $TENANT" \
  -H "Content-Type: application/json" -d '{"code": "SAVE10"}'
```

**Expected**: `422`, message `coupon-unavailable` — **not** a 500 container
error. Item flows (GET/POST/PUT/DELETE on items) continue to work.

---

## Scenario 9 — expiry reset

Set `CART_EXPIRY_DAYS=0` (or update the cart's `expires_at` to a past
timestamp), then `GET /cart`.

**Expected**: `200`, `data.items.data === []`, `items_count === 0` — the
expired cart is treated as empty. The `ExpireCartsJob` (next scenario)
eventually deletes it.

---

## Scenario 10 — ExpireCartsJob runs

```bash
php artisan schedule:list | grep ExpireCarts
php artisan queue:work --once   # after dispatching the scheduled job
```

**Expected**: `ExpireCartsJob` is registered at `everyFifteenMinutes`; when
dispatched, carts with `expires_at <= now()` are deleted; no exception.

---

## Out of scope for these scenarios

- Hard stock rejection at checkout (Order module).
- Real coupon/shipping responses (Coupon/Shipping modules).
- Guest cart + merge-on-login (deferred feature).
