# Cart Module Audit

> **Status**: Draft
> **Spec Type**: AUDIT
> **Phase**: Shopping phase (per `documentation/ecommerce-roadmap.md`)
> **Feature ID**: 045
> **Module**: `Modules/Cart/`

## Overview

Cart is the checkout entry point: it holds a buyer's line items, resolves
server-side prices on every mutation, applies coupons, and estimates shipping.
This audit verifies the module's real, already-built implementation against
`documentation/modules/cart.md`, the constitution, and sibling module
`Wishlist` (same tier, same tenant-resolution pattern, same class of
cross-tenant catalog gap already found and specced in `044-wishlist-audit`).

## Problem / Current State

`Modules/Cart/` is **fully implemented**, not scaffolded — the status note in
`documentation/modules/cart.md` ("Scaffolded — stubs") is stale.

What exists today:
- **Models**: `Cart` (`tenant_id`, `user_id`, coupon fields, currency, all
  totals) and `CartItem` (`cart_id`, `tenant_id`, `variant_id`, `quantity`,
  price-snapshot fields), both `Filterable`. `Cart::scopeActive()`/`isExpired()`
  correctly implement the "no guest cart" business rule (`user_id` NOT NULL,
  no `session_id` column) documented in the doc's own "Business Rules"
  section — this correctly contradicts and supersedes the doc's separate
  "Business Feature Brief" section, which describes an aspirational
  guest-cart-via-token flow that was never built; the doc itself is internally
  inconsistent and should be reconciled as a follow-up, not treated as a code
  gap.
- **Service/Repository/Contract layer**: `CartServiceInterface` → `CartService`
  (extends `BaseService`), backed by `CartRepository`/`CartItemRepository`.
  Bound in `CartServiceProvider::registerServices()`.
- **User-guard controller**: `CartController` (`auth:user-api`) with `index`,
  `store`, `update`, `destroy`, `applyCoupon`, `removeCoupon`,
  `shippingEstimate` — 7 actions total, routed via `user-api.php`.
- **Cross-module contracts**: `CouponEligibilityInterface` and
  `ShippingEstimatorInterface` are both resolved lazily via the container
  (not direct Eloquent imports), correctly mirroring the FlashSale/Coupon
  precedent for module-first layering (Constitution Principle II). Coupon and
  Shipping are optional at runtime — a missing binding raises
  `FeatureUnavailableException`, mapped to a clean 422, not a crash.
- **Business rules already correctly implemented**: server-authoritative
  pricing via `PriceResolverInterface` on every mutation (client-sent totals
  ignored by design), `bcmath`-based decimal arithmetic throughout
  `recalculate()`, a `DB::transaction` + `lockForUpdate()` on
  `getOrCreateForUser()` to prevent duplicate-cart races, lazy expiry-reset on
  read (`list()` clears an expired cart's items instead of serving stale
  data), and soft-clamped quantity against `InventoryService::getBalance()`
  when a balance row exists and is positive.
- **No Admin/Tenant/Vendor controllers, routes, or ACL config** — confirmed
  correct against the doc's own actor table ("Vendor Admin: None (cart is
  buyer-private)"; Tenant Admin's abandoned-cart report is explicitly Phase 2).

Confirmed defects, found by reading the code end-to-end and against sibling
`Wishlist` (audited in this same tier, `044-wishlist-audit`):

1. **Missing-tenant-header crashes 4 of 7 endpoints.**
   `CartController::resolveTenantId()` returns `?int`. `index()`, `update()`,
   and `destroy()` explicitly check for `null` and return a clean 422.
   `store()`, `applyCoupon()`, `removeCoupon()`, and `shippingEstimate()` do
   **not** — all four call `resolveCart()`, which calls
   `getOrCreateForUser(int $userId, int $tenantId)` (non-nullable `int`) with
   `null`, raising an uncaught `TypeError` (not caught by `catch (Exception
   $e)`, since `TypeError` extends `Error`). This is the identical defect
   class found and already specced for `Wishlist` in `044-wishlist-audit` —
   that spec's own claim that "Cart checks `$tenantId === null` before every
   action" is **only true for 3 of Cart's 7 actions**; this audit corrects
   that record and closes the gap in Cart itself.

2. **No cross-tenant catalog check on the added/priced variant.**
   `CartService::addItem()` calls `ProductVariant::find($variantId)` (global
   existence only) with no check that the variant's product belongs to the
   cart's tenant. `clampQuantity()`'s stock check silently **passes through
   unchecked** (`checked = false`, requested quantity applied as-is) whenever
   `InventoryService::getBalance()` throws or returns no row — which is
   exactly the situation for a variant with no inventory row in this tenant.
   `CartItem::isAvailable()`/`issues()` mirror `Wishlist`'s pre-fix pattern —
   neither checks `variant.product.tenant_id` against the cart's own
   `tenant_id`. Net effect: a foreign-tenant product can be silently added to
   a cart, priced, and pushed toward checkout with zero tenant-ownership
   validation anywhere in the pipeline. This is the same class of bug
   `044-wishlist-audit` closes for Wishlist — direct precedent to reuse here.

3. **The documented "cannot checkout if quantity exceeds stock" rule has no
   enforcement point.** `documentation/modules/cart.md`'s Business Rules
   section states: "A cart cannot be checked out if any item has quantity >
   available stock." `CartService::validate()` — the method whose own
   docblock says it's a "pre-checkout readiness check" — only calls
   `CartItem::isAvailable()`/`issues()`, neither of which considers stock at
   all; they check only `is_active` flags. `clampQuantity()` is a *soft*,
   best-effort clamp applied only at add/update time, and even then it does
   **not** clamp when `$available <= 0` (the `$available > 0 &&...` guard
   means a zero-stock variant is added at the full requested quantity,
   unclamped). Stock can also silently drift below cart quantity between
   add-time and checkout-time (e.g. another buyer depletes it) with no
   re-check anywhere. There is currently no path in this module that would
   ever block checkout for an oversold line.

4. **`cart.max_items` config is declared but never enforced.**
   `config/config.php` documents a `max_items` (default 50) cap "on the number
   of distinct variant lines per cart," mirroring Wishlist's enforced
   `wishlist.max_items`. A repo-wide grep (`grep -rn "max_items" -r
   Modules/Cart/App/`) confirms it is read nowhere in the service or
   controller — carts can grow unbounded.

5. **Three Provider files are missing `declare(strict_types=1);`**:
   `CartServiceProvider.php`, `RouteServiceProvider.php`,
   `EventServiceProvider.php` — identical pattern to the same finding in
   `044-wishlist-audit`, likely both inherited unmodified from the module
   scaffold template.

## Outcome

All seven Cart endpoints return the project's standard error envelope (never
a raw framework exception) when tenant context is missing; a variant can only
enter a cart, be priced, or pass pre-checkout validation when its product
belongs to the cart's own tenant; a cart line whose quantity exceeds current
available stock is surfaced by `validate()` as a checkout-blocking issue; the
`max_items` cap is actually enforced; and every PHP file in the module
declares strict types.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| User (buyer) | `user-api` | View/add/update/remove cart items, apply/remove coupon, estimate shipping | Own `(tenant_id, user_id)` cart |

## User Stories

- As a **buyer**, I want a missing or invalid tenant context to give me a
  clear error on every cart action (not just some of them), so that the API
  never returns an unexplained server error while I'm shopping.
- As a **buyer**, I want my cart to only ever contain products actually sold
  on the tenant storefront I'm shopping on, so that I never get charged for
  or shipped a product from the wrong storefront.
- As a **buyer**, I want checkout blocked when a line's quantity exceeds what's
  actually in stock, so that I'm never charged for something that can't ship.
- As a **buyer**, I want a sane limit on how many distinct items my cart can
  hold, so that a runaway client or bot can't bloat my cart indefinitely.

## Functional Requirements

### Tenant-context error handling

**REQ-045-001**: Every Cart endpoint returns a clean validation error, not a
server error, when the tenant context cannot be resolved.
- Acceptance: Calling `POST /api/user/v1/cart/items`, `POST
  /api/user/v1/cart/coupon`, `DELETE /api/user/v1/cart/coupon`, or `POST
  /api/user/v1/cart/shipping-estimate` with no `X-Tenant-Id` header (and no
  `tenant_id` query fallback) returns a 422 with the standard response
  envelope, matching `index()`/`update()`/`destroy()`'s existing behavior.

### Cross-tenant catalog integrity

**REQ-045-002**: A variant can only be added to, priced within, or pass
pre-checkout validation for, a cart whose tenant matches the variant's own
product's tenant.
- Acceptance: Attempting to add a variant belonging to a different tenant's
  product returns a 404 (treated as "variant not found" — same resolution as
  `044-wishlist-audit`'s REQ-044-002); an existing cart line referencing a
  foreign-tenant variant (e.g. legacy data) is treated as unavailable and
  surfaced as a checkout-blocking issue, never silently accepted.

### Stock-integrity at checkout

**REQ-045-003**: `validate()` blocks checkout when any line's quantity
exceeds the variant's currently available stock, independent of whether the
line was clamped correctly at add-time.
- Acceptance: A cart line whose quantity exceeds current available inventory
  produces an `insufficient-stock`-class issue from `validate()`, even if
  stock dropped after the item was added. `validate()` is report-only — it
  never mutates the cart line's quantity as a side effect; the buyer must
  explicitly adjust the quantity via the existing update endpoint, consistent
  with the other three existing issue codes (`variant-deleted`,
  `variant-inactive`, `product-inactive`), which are also report-only.

### Cart size limit

**REQ-045-004**: A cart cannot exceed `cart.max_items` distinct variant lines.
- Acceptance: Adding a new (not-already-present) variant when the cart already
  holds `max_items` distinct lines is rejected with a clear error, mirroring
  Wishlist's enforced `wishlist.max_items` cap.

### Engineering hygiene

**REQ-045-005**: Every PHP file in the Cart module declares
`declare(strict_types=1);` per the constitution's mandatory rule.
- Acceptance: `CartServiceProvider.php`, `RouteServiceProvider.php`, and
  `EventServiceProvider.php` each carry the declaration.

## Compliance Gaps

| Gap | Source | Severity |
|---|---|---|
| `store`/`applyCoupon`/`removeCoupon`/`shippingEstimate` (4 of 7 actions) let a missing tenant header raise an uncaught `TypeError` (raw 500) instead of the standard error envelope | Constitution (response-envelope convention); sibling `index`/`update`/`destroy` precedent within the same module | High |
| No check that an added/priced variant's product belongs to the resolved tenant — cross-tenant product can enter a cart, get priced, and approach checkout unvalidated | Constitution Principle I (tenant isolation); `044-wishlist-audit` precedent | High |
| Documented rule "cannot checkout if quantity > available stock" has no enforcement point in `validate()`/`issues()` | `documentation/modules/cart.md` Business Rules | High |
| `cart.max_items` config declared but never read/enforced anywhere in the module | `documentation/modules/cart.md` (implied cap, mirrors Wishlist's enforced equivalent) | Medium |
| `CartServiceProvider.php`, `RouteServiceProvider.php`, `EventServiceProvider.php` missing `declare(strict_types=1);` | Constitution (strict types mandatory) | Medium |
| `documentation/modules/cart.md` status banner says "Scaffolded — stubs" and its "Business Feature Brief" section describes an unbuilt guest-cart flow that contradicts its own "Business Rules" section | Documentation drift/internal inconsistency | Low |

## Success Criteria

- Missing tenant context on any of the 7 cart endpoints returns the same clean
  422 envelope, with zero raw framework exceptions surfaced to the client.
- A cart can never contain, price, or pass pre-checkout validation for a
  variant whose product belongs to a different tenant than the cart itself.
- A cart line with quantity exceeding current available stock always blocks
  checkout via `validate()`, regardless of when the stock changed.
- A cart cannot exceed `cart.max_items` distinct lines.
- 100% of Cart module PHP files declare strict types.

## Tenant Isolation Rules

- `carts` and `cart_items` are scoped to a single tenant (tenant column on
  both tables, `(tenant_id, user_id)` lookup); already correctly resolved from
  the `X-Tenant-Id` header (or `tenant_id` query fallback) inside the
  controller — never from the request body. This audit only closes the gap
  where a *missing* value isn't handled uniformly across all 7 actions.
- New rule this audit adds: an added/priced variant's own tenant (via
  `variant.product.tenant_id`) must match the cart's tenant at add-time and at
  validate-time — closing the cross-tenant catalog gap, identical in shape to
  `044-wishlist-audit`'s REQ-044-002.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| `Cart` | One active cart per `(tenant_id, user_id)` | Yes |
| `CartItem` | Line item referencing a soft-referenced variant | Yes (own `tenant_id` column, plus must match variant's product tenant per REQ-045-002) |

## Reference Modules

- `Wishlist` (`044-wishlist-audit`) — direct precedent for both the null-tenant-guard fix and the cross-tenant variant-check fix; both modules share the identical bug shape and the identical fix shape.
- `Product` — source of truth for `tenant_id` ownership on the catalog side (`products.tenant_id`).
- `Inventory` — source of truth for `getBalance()`'s availability semantics, used by REQ-045-003's stock-integrity check.

## Documentation Sources

- `documentation/modules/cart.md`
- `documentation/multitenancy.md`
- `documentation/business-rules.md` (Cart section)
- `documentation/api-reference.md` (User-guard cart endpoints)
- `.specify/memory/constitution.md`
- `specs/044-wishlist-audit/spec.md` (sibling precedent for both High findings)

## Edge Cases

- A cart item's variant is later reassigned to a different tenant's product (e.g. vendor re-onboarding) — REQ-045-002's checks must catch this retroactively at `validate()` time, not only at add-time.
- Stock is available at add-time but depleted by a concurrent buyer before checkout — REQ-045-003 must catch this at `validate()` time even though `clampQuantity()` already did its job correctly at add-time.
- `cart.max_items` is reached, then a buyer increases the *quantity* of an already-present line (not a new distinct variant) — REQ-045-004 only blocks new distinct lines, not quantity increases on existing lines.

## Assumptions

- REQ-045-002's fix checks `variant.product.tenant_id === cart.tenant_id`; it does not additionally verify vendor-tenant `approved` status (same assumption as `044-wishlist-audit`, for the same reason — a suspended vendor's items are already caught via the existing `is_active` cascade).
- REQ-045-002's cross-tenant-add rejection returns 404 (not 422), and a legacy cross-tenant line already in the cart is still shown in `GET /cart` (badged unavailable via `issues()`), not silently hidden — both decisions reuse `044-wishlist-audit`'s already-clarified answers verbatim, since the two modules share the identical bug shape and the same buyer-facing convention should apply to both.
- REQ-045-003's `insufficient-stock` issue code is additive to the existing `issues()` array shape (`variant-deleted`, `variant-inactive`, `product-inactive`) — no breaking change to that contract.
- REQ-045-004's cap-reached error follows Wishlist's existing convention: a thrown exception mapped to a 422 response by the controller's existing catch block, not a new status code.
- No new migration is needed for any of the five findings — all are service/controller/model-layer logic changes against existing columns and existing config.

## Dependencies

- **Requires**: `Product` (035, already audited), `Wishlist` (044, audited in this same tier — supplies the precedent for both High findings), `Inventory` (049, scheduled later this tier's fulfillment-core tier — REQ-045-003 depends on `InventoryServiceInterface::getBalance()`'s existing contract, not on Inventory's own audit being complete first).
- **Enables**: `Order`/checkout work (050, Tier 7) can rely on a Cart module confirmed free of cross-tenant leakage and with a real stock-integrity gate at `validate()`.

## Out of Scope

- Guest/session cart support (explicitly not built, and the "no guest cart" business rule is correct as implemented — the doc's contradictory Business Feature Brief section is a documentation fix, not a code gap).
- Admin/Tenant/Vendor cart surfaces, including the Phase 2 abandoned-cart report.
- Concurrent-mutation conflict resolution (versioned cart etag) — explicitly Phase 2 per the doc's Risks & Edge Cases section.
- Raising or changing the `cart.max_items` or `cart.expiry_days` default values.

## Clarifications

### Session 2026-07-09

- Q: When `validate()` finds a cart line whose quantity exceeds current available stock, should it just report the issue or auto-clamp the quantity as a side effect? → A: Report-only — flag `insufficient-stock`, buyer must adjust quantity via `update()` themselves (consistent with the other 3 existing issue codes, all report-only)
