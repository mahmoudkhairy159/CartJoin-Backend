# Cart Module

> **Status**: Draft
> **Phase**: Phase 3 — Shopping (P1)
> **Feature ID**: 019

## Overview

Gives each authenticated buyer a persistent, server-priced shopping cart per
tenant storefront. Buyers add product variants, adjust quantities, remove
items, and (when their dependent modules ship) apply a coupon and request a
shipping estimate. **All prices are resolved server-side on every mutation**
through the Pricing module's `PriceResolver::forCart()` pipeline — client-
submitted totals are ignored by design. The cart feeds the future Checkout/
Order module with trustworthy, re-validated totals.

A cart is **strictly tenant-scoped**: a buyer has at most one active cart per
tenant, and carts never mix items across tenants. There is **no guest/session
cart** in MVP — `carts.user_id` is NOT NULL and there is no `session_id`
column (per the scaffolded migration and the doc body's explicit "no guest
support" statement). Guest carts, merge-on-login, and abandoned-cart reports
are out of scope and deferred to a later feature.

Coupon, Shipping, and Promotion modules are scaffolded only. Cart consumes
them through **port interfaces resolved lazily out of the container** (the
same dependency-inversion pattern Wishlist used for `CartServiceInterface`):
the cart's item, total, and recalculation flows work fully today via the
implemented Pricing module; coupon/shipping/promotion endpoints exist but
return a clear "feature-unavailable" response until those modules ship a
binding.

## Clarifications

### Session 2026-07-04

- Q: Guest/session carts? → A: **Authenticated users only.** Honor the
  existing schema (`user_id` NOT NULL, no `session_id`). Guest carts and
  merge-on-login deferred to a later feature. Matches Wishlist's auth-only
  decision and the already-shipped migration.
- Q: How to handle Coupon/Shipping/Promotion dependencies (scaffolded only)? →
  A: **Port interfaces + lazy container resolution.** Define
  `CouponEligibilityInterface`, `ShippingEstimatorInterface`, and rely on
  `PriceResolverInterface` (already implemented) for promotion/coupon/tax
  inside the price pipeline. Item + total + recalculate flows work today;
  coupon-apply/remove and shipping-estimate endpoints resolve their port
  lazily and throw a typed `FeatureUnavailableException` (→ 422 / 503) until
  the binding ships.
- Q: Cart expiry + ExpireCartsJob in MVP? → A: **Yes.** `expires_at` stamped
  on create/refresh (`now() + expiry_days`, default 7, configurable). An
  `ExpireCartsJob` runs every 15 minutes (registered in the module's
  schedule) and deletes expired carts. Expired carts are also detected lazily
  on read and reset.
- Q: Stock enforcement on add/update? → A: **Soft check.** Query Inventory
  via `InventoryServiceInterface::getBalance()`; if the requested qty exceeds
  available stock, **clamp to available** and return 200 with a
  `quantity-adjusted` notice (never 422). Hard stock rejection is reserved
  for checkout (the future Order module) per the doc's intent.

## Actors

| Actor | Guard | Primary Goal |
|-------|-------|--------------|
| User (buyer) | `auth:user-api` | Build, view, adjust, and clear their own per-tenant cart with always-trustworthy totals |
| Tenant Admin | `auth:tenant-api` | (Phase 2) Abandoned-cart reports for their tenant |
| Vendor Admin | `auth:vendor-api` | None — cart is buyer-private |

## User Stories

- As a **buyer**, I want my cart to persist across sessions and devices, so
  that I can come back and check out later.
- As a **buyer**, I want cart line prices resolved server-side on every
  change, so that the displayed total is always what I'll be charged.
- As a **buyer**, I want to add a product variant to my cart, so that
  re-adding the same variant increases the quantity instead of duplicating.
- As a **buyer**, I want to adjust item quantities (including setting 0 to
  remove), so that I can fix mistakes.
- As a **buyer**, I want unavailable variants (deleted / inactive) flagged
  in my cart, so that checkout never fails silently.
- As a **buyer**, I want to apply a coupon code (when Coupon ships), so that
  I receive my earned discount.
- As a **buyer**, I want a shipping estimate before checkout (when Shipping
  ships), so that I know the full cost upfront.

## Functional Requirements

### Cart lifecycle

**REQ-019-001**: Each authenticated buyer has at most one active cart per
tenant storefront.
- Acceptance: Adding the first item auto-creates the cart; the
  `(tenant_id, user_id)` pair uniquely identifies the active cart. A buyer
  shopping on a second tenant gets a separate cart.

**REQ-019-002**: A buyer can only ever see and act on their own cart for the
current tenant.
- Acceptance: A request that targets another buyer's cart or cart item
  returns **404**, not 403. `tenant_id` and `user_id` are always taken from
  resolved context.

**REQ-019-003**: The cart is resolved from the resolved tenant context, never
from the request body.
- Acceptance: Tenant is read from the `X-Tenant-Id` header (with documented
  fallback). A buyer never supplies `tenant_id` in the body to target another
  storefront.

**REQ-019-004**: A buyer can view their cart with all line items, totals, and
per-item availability flags.
- Acceptance: `GET /api/user/v1/cart` returns the cart with items eager-loaded
  (variant + product + image), per-line `unit_price`/`line_total`, an
  `is_available` flag, and cart-level `subtotal`, `discount_total`,
  `tax_total`, `shipping_total`, `grand_total`. A read triggers a fresh
  recalculation.

### Items

**REQ-019-005**: A buyer can add a product variant to their cart with a
quantity.
- Acceptance: `POST /api/user/v1/cart/items { variant_id, quantity }` adds
  the variant. If the variant is already in the cart, quantities are summed.
  Returns 201 for a new line, 200 for an updated line.

**REQ-019-006**: Cart items reference specific product variants, never parent
products.
- Acceptance: Adding "Red Shoes, Size 42" creates a cart item for that exact
  variant via `variant_id`. Parent `product_id` is reached only through the
  variant relation.

**REQ-019-007**: A buyer can update the quantity of a cart item; quantity = 0
removes the item.
- Acceptance: `PUT /api/user/v1/cart/items/{item} { quantity }` updates the
  line. `quantity = 0` deletes the line and returns 200 with a `removed`
  message. Quantity is a positive integer otherwise (422 on invalid).

**REQ-019-008**: A buyer can remove a cart item.
- Acceptance: `DELETE /api/user/v1/cart/items/{item}` deletes the line and
  returns 200. Removing a line not in the buyer's cart returns 404.

### Pricing & totals

**REQ-019-009**: Every cart mutation (add/update/remove/coupon/shipping)
triggers a full server-side recalculation. Client-submitted totals are
ignored.
- Acceptance: Each item's `unit_price` is resolved via
  `PriceResolverInterface::forCart()`. The cart's `subtotal`,
  `discount_total`, `tax_total`, and `grand_total` are recomputed from the
  price quotes and persisted. A client that sends `grand_total` in the body
  has no effect on the stored value.

**REQ-019-010**: The current price is captured as a snapshot at add-time but
always recalculated server-side at every read and at checkout.
- Acceptance: `cart_items.unit_price` holds the snapshot; the canonical
  source is the live `PriceResolver` quote re-run on every GET. A price
  change between mutations is reflected in the next cart read.

### Stock & availability

**REQ-019-011**: Adding or updating a quantity beyond available stock is
**soft-clamped**, not rejected.
- Acceptance: When the requested qty exceeds
  `InventoryServiceInterface::getBalance()` available stock, the line is
  clamped to the available qty and the response includes a
  `quantity_adjusted` notice and the `requested` vs `applied` quantities.
  Hard rejection is deferred to checkout.

**REQ-019-012**: Cart GET surfaces a per-line `is_available` flag and an
`issues[]` array, so unavailable variants are visible.
- Acceptance: A line whose variant was deactivated or deleted has
  `is_available: false` and a matching entry in `issues[]` (e.g.
  `variant-inactive`, `variant-deleted`). Checkout is blocked until resolved
  (enforced in the Order module; surfaced read-only here).

### Coupon (lazy port)

**REQ-019-013**: A buyer can apply one coupon code to their cart.
- Acceptance: `POST /api/user/v1/cart/coupon { code }` validates the code
  through `CouponEligibilityInterface` (when Coupon ships a binding) and
  re-runs recalculation. Only one coupon per cart at a time; applying a new
  code replaces the previous. **Until the binding ships, the endpoint returns
  422 with a `coupon-unavailable` message.**

**REQ-019-014**: A buyer can remove the applied coupon.
- Acceptance: `DELETE /api/user/v1/cart/coupon` clears `coupon_id`,
  `coupon_code`, `coupon_discount` and recalculates. **Until the binding
  ships, returns 422 `coupon-unavailable`.**

### Shipping estimate (lazy port)

**REQ-019-015**: A buyer can request a shipping estimate by providing a
destination address.
- Acceptance: `POST /api/user/v1/cart/shipping-estimate { address }` returns
  available shipping methods and rates via `ShippingEstimatorInterface` (when
  Shipping ships a binding). When no shipping zone matches the destination,
  returns an explicit `shipping-unavailable` response, never a zero/default
  rate. **Until the binding ships, returns 422 `shipping-unavailable`.**

### Expiry

**REQ-019-016**: Carts expire after a configurable window (default 7 days).
- Acceptance: `expires_at` is stamped `now() + config('cart.expiry_days', 7)`
  on cart creation and refreshed on every mutation. An expired cart is
  treated as empty/reset on read (items soft-deleted) and the
  `ExpireCartsJob` cleans up expired carts every 15 minutes.

## Success Criteria

- A buyer adds a variant, sees the server-resolved unit price, and the
  cart's `grand_total` matches `Σ(unit_price × qty)` exactly.
- Re-adding an existing variant sums quantities instead of duplicating the
  line.
- Setting a line's quantity to 0 removes it; deleting a line returns 404 on
  the second call.
- A buyer cannot read or mutate another buyer's cart — such requests return
  404.
- An expired cart (set `expiry_days=0` for testing) is reset on the next read.
- Adding a quantity above available stock clamps to available and returns a
  `quantity_adjusted` notice, not a 422.
- Coupon/shipping endpoints return a clear `feature-unavailable` (422)
  response until their modules ship bindings, without breaking item flows.

## Tenant Isolation Rules

- Carts and cart items are fully scoped to the tenant. A buyer's cart on
  Tenant A is completely separate from any cart on Tenant B — no
  cross-tenant cart mixing ever.
- `tenant_id` is taken from the resolved tenant context (`X-Tenant-Id`
  header), never from the request body.
- A request targeting a cart or cart item belonging to another tenant (or
  another buyer) returns **404, not 403**.
- Coupon codes (when supported) are unique per tenant; a code from another
  tenant's promotion returns "not found."

## Edge Cases

- A variant deactivated or deleted after being added to the cart remains in
  the cart but is flagged `is_available: false` with an `issues[]` entry.
  Checkout (Order module) blocks until the buyer removes it.
- A price change between the last cart mutation and the next read is
  reflected via the always-re-run `PriceResolver` — no stale totals.
- Concurrent mutations from two devices use last-write-wins per line (the
  unique `(cart_id, variant_id)` constraint plus atomic updates).
- If the Inventory port cannot be resolved (e.g. Inventory module disabled),
  add/update proceeds without clamping and the response carries an
  `inventory-unchecked` notice.

## Assumptions

- The Pricing module (`PriceResolverInterface`) is the single source of truth
  for unit prices, taxes, and per-line discounts; Cart never trusts
  client-submitted money.
- The Inventory module (`InventoryServiceInterface`) is implemented and
  provides `getBalance()`; Cart uses it for soft clamping only.
- Hard stock reservation happens at checkout initiation (Order module), not
  at add-to-cart — consistent with the doc's "Reserve stock at checkout
  initiation (recommended)" open decision.
- Cart cleanup (expired carts) runs as a scheduled job every 15 minutes.
- Coupon/Promotion/Shipping modules will ship concrete port bindings later;
  Cart's contract is fixed now so those modules only need to register a
  binding.

## Dependencies

- **Requires**: 001-platform-multitenancy, 002-auth-authorization,
  003-product-catalog (cart items reference variants), 017-pricing
  (`PriceResolverInterface` — implemented), Inventory
  (`InventoryServiceInterface` — implemented, soft clamp only).
- **Optional (lazy ports)**: Coupon (`CouponEligibilityInterface`),
  Shipping (`ShippingEstimatorInterface`) — not yet implemented; Cart works
  without them.
- **Enables**: 007-orders-inventory (checkout consumes the cart),
  009-shipping-fulfillment (shipping estimate), 013-gift-cards-loyalty
  (gift cards applied at cart stage).

## Out of Scope

- Guest/session carts and merge-on-login (deferred).
- Multiple simultaneous carts per buyer (one active cart per tenant).
- Cart sharing or collaborative carts.
- Abandoned-cart recovery emails (Phase 2 / later feature).
- Hard stock reservation at add-to-cart (reserved for checkout).
- Tenant-admin abandoned-cart reporting (Phase 2).
- Automatic promotion configuration UI (handled in the Promotion module).
