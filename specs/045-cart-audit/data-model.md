# Data Model: Cart Module Audit

No schema changes. This audit is a logic-layer fix; the entities below are
documented as-is (already implemented) to record the fields the new checks
depend on.

## Entities

### Cart (`carts` table — unchanged)

| Field | Type | Notes |
|---|---|---|
| `id` | bigint unsigned PK | — |
| `tenant_id` | bigint unsigned, FK → `tenants`, cascade | Resolved tenant context |
| `user_id` | bigint unsigned, FK → `users`, cascade | Owning buyer — NOT NULL (no guest cart) |
| `coupon_id` / `coupon_code` / `coupon_discount` | nullable / nullable / decimal(10,2) | Set by `applyCoupon()` |
| `currency_id` | bigint unsigned, FK → `currencies`, restrict | — |
| `subtotal`, `discount_total`, `tax_total`, `shipping_total`, `grand_total` | decimal(10,2) | Recomputed by `recalculate()` on every mutation |
| `expires_at` | nullable timestamp | Drives `isExpired()`/`scopeActive()` |

### CartItem (`cart_items` table — unchanged)

| Field | Type | Notes |
|---|---|---|
| `id` | bigint unsigned PK | — |
| `cart_id` | bigint unsigned, FK → `carts`, cascade | — |
| `tenant_id` | bigint unsigned, FK → `tenants`, cascade | Denormalized copy of the parent cart's tenant |
| `variant_id` | bigint unsigned, **no FK** (intentional soft reference) | References `product_variants.id` |
| `quantity`, `unit_price`, `unit_discount`, `tax_amount`, `line_total` | integer / decimal(10,2) ×4 | Price fields recomputed by `recalculate()` |

**Uniqueness**: `(cart_id, variant_id)` — no duplicate variant lines per cart.

### Relevant fields on upstream entities (read-only from Cart's perspective)

| Entity | Field | Used by |
|---|---|---|
| `Modules\Product\App\Models\Product` | `tenant_id` | REQ-045-002's new cross-tenant check, via `CartItem::variant->product->tenant_id` |
| `Modules\Product\App\Models\ProductVariant` | `is_active` | Already used by `isAvailable()` |
| `Modules\Inventory\App\Contracts\InventoryServiceInterface` | `getBalance($variantId, $tenantId)->available` | Already used by `clampQuantity()`; reused (read-only) by REQ-045-003's new `insufficient-stock` issue |

## New Validation Rules (logic-only, no schema change)

1. **Cross-tenant match** (REQ-045-002): `CartItem.tenant_id` MUST equal
   `CartItem.variant.product.tenant_id`. Enforced at write time in
   `CartService::addItem()` (throws `CartItemNotFoundException` → 404) and at
   read time in `CartItem::isAvailable()`/`issues()`.

2. **Stock sufficiency** (REQ-045-003): `CartItem.quantity` SHOULD NOT exceed
   `InventoryServiceInterface::getBalance($variant_id, $tenant_id)->available`.
   Surfaced as a new `insufficient-stock` issue code in `CartItem::issues()`,
   read-only (no quantity mutation).

3. **Line-count cap** (REQ-045-004): count of distinct `cart_items` rows for
   a given `cart_id` MUST NOT exceed `config('cart.max_items', 50)` when
   inserting a genuinely new line (existing-variant quantity increases are
   exempt). Enforced in `CartService::addItem()`.

No new column, index, or migration is introduced — all three rules compare
already-existing columns/config reached via existing Eloquent relations or an
already-injected service contract.

## State / Lifecycle

No new states. Existing lifecycle (`created → recalculated-on-every-mutation
→ removed (delete) or expired (bulk-deleted by ExpireCartsJob / lazy
expiry-reset on read`) is unchanged; `isAvailable()`/`issues()`'s output now
also depends on the two new rules (cross-tenant match, stock sufficiency) in
addition to the existing `is_active` flags.
