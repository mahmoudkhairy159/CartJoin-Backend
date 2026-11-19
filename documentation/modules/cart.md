> Updated guest shopping contract: see [guest checkout](../guest-checkout.md). The authenticated-only restriction below is superseded by the explicit restricted guest surface.

﻿# Cart Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Implemented — fully functional User-guard surface (12 actions). No Admin/Tenant/Vendor surface (correct for MVP; Phase 2 per this doc). See the [Module Status Matrix](../README.md#module-status-matrix).

**Namespace**: `Modules\Cart`
**Guard**: `auth:user-api` (User) — only authenticated users can have a cart
**Route file**: `user-api.php`
**Priority**: P1 — core shopping module; depends on Product, Pricing, Inventory, Currency (hard), Coupon, Shipping, GiftCard and Loyalty (lazy optional ports); consumed by Invoice's `CheckoutService` and Wallet's checkout service

## Responsibility

Manages User shopping carts: line items referencing product variants,
server-authoritative price snapshots via `PriceResolverInterface` on every mutation,
coupon, gift-card and loyalty-tender application, shipping estimation, and cart
expiry. Serves as the checkout entry point —
`Modules\Invoice\App\Services\CheckoutService` reads the cart, calls `validate()` for readiness, and calls `clearAfterCheckout()`
inside the placement transaction (so a rollback restores the cart). Wallet's
checkout service reads the tender snapshot via `CartContextInterface::
activePayableContext()`.

**Only authenticated users can have a cart.** There is no guest/session cart
support — `carts.user_id` is NOT NULL and there is no `session_id` column.
The guest-cart-via-token flow described in earlier planning was never built and
is explicitly out of scope (see Business Rules).

## Models

| Model | Table | Key Fields |
|---|---|---|
| `Cart` | `carts` | `tenant_id`, `user_id`, `coupon_id`, `coupon_code`, `coupon_discount`, `currency_id` (FK→currencies), `subtotal`, `discount_total`, `tax_total`, `shipping_total`, `grand_total`, `expires_at` |
| `CartItem` | `cart_items` | `cart_id`, `tenant_id`, `variant_id`, `quantity`, `unit_price`, `unit_discount`, `tax_amount`, `line_total` |

## Layer Inventory

| Layer | Details |
|---|---|
| **Contracts** | `CartServiceInterface`, `CartContextInterface` (Wallet payable snapshot), `CartQuoteInterface` (shared cart and placement quote), and `ShippingEstimatorInterface` (shipping options) |
| **Service** | `CartService extends BaseService implements CartServiceInterface, CartContextInterface` — injects `CartRepository`, `CartItemRepository`, `PriceResolverInterface`, `InventoryServiceInterface`, `CurrencyServiceInterface`, `Container` |
| **Repositories** | `CartRepository`, `CartItemRepository` (both extend `CustomBaseRepository`) — injected as concrete classes, not via repository interfaces |
| **DTOs** | `CartValidationResult` (readonly, `fromIssues()`, issue codes: `variant-deleted`, `variant-inactive`, `product-inactive`, `product-cross-tenant`, `insufficient-stock`), `AddItemResult` (readonly: `item`, `wasCreated`, `adjustment`, `inventoryChecked`), `UpdateItemResult` (readonly: `item`, `adjustment`, `inventoryChecked`) |
| **Exceptions** | `CartItemNotFoundException extends RuntimeException`, `FeatureUnavailableException` |
| **Jobs** | `ExpireCartsJob` (tenant-scoped, wrapped in `FanOutTenantsJob`) — scheduled every 15 minutes via `CartServiceProvider::configureSchedules()` |
| **Requests** | `StoreCartItemRequest`, `UpdateCartItemRequest`, `ApplyCouponRequest`, `ApplyGiftCardRequest`, `PreviewLoyaltyRedemptionRequest`, `ApplyLoyaltyRedemptionRequest`, `ShippingEstimateRequest` (all `User/`, extending `BaseFormRequest`) |
| **Resources** | `CartResource`, `CartItemResource` (under `App/resources/User/Cart/`) |
| **Filters** | `CartFilter`, `CartItemFilter` (eloquentfilter) |
| **Config** | `config/config.php` — `expiry_days` (7, env `CART_EXPIRY_DAYS`), `max_items` (50, env `CART_MAX_ITEMS`), `default_currency` (USD) |

### Key Service Methods
- `getOrCreateForUser(int $userId, int $tenantId): Cart` — upsert active cart with `DB::transaction` + `lockForUpdate()` to prevent duplicate-cart races
- `addItem(Cart $cart, int $variantId, int $qty = 1): mixed` — tenant-match check, stock clamp, cap enforcement with `lockForUpdate()` + unique-constraint catch for race safety; result consumed via `consumeAddResult()` returning an `AddItemResult` DTO
- `updateItem(CartItem $item, int $qty): ?CartItem` — `null` when qty ≤ 0 removed the line; quantity save and recalculate in a single `DB::transaction`; result consumed via `consumeUpdateResult()` returning an `UpdateItemResult` DTO
- `removeItem(CartItem $item): bool`
- `applyCoupon(Cart $cart, string $code): Cart` / `removeCoupon(Cart $cart): Cart`
- `applyGiftCard(Cart $cart, string $rawCode, string $requestedAmount): array` / `removeGiftCard(Cart $cart, int $applicationId): void` — delegated to `GiftCardCheckoutInterface`
- `previewLoyalty(Cart $cart, int $pointsRequested): array` (side-effect-free) / `applyLoyalty(Cart $cart, int $points, string $idempotencyKey, string $policyChecksum): array` / `removeLoyalty(Cart $cart): void` — delegated to `LoyaltyCheckoutInterface`
- `estimateShipping(Cart $cart, array $address): array` — returns `array<int, array{method, rate, eta}>`
- `recalculate(Cart $cart): Cart` — recomputes all totals server-side via `PriceResolverInterface::forCart()`
- `validate(Cart $cart): CartValidationResult` — pre-checkout readiness check; eager-loads `items.variant.product` to prevent N+1, then iterates model `issues()` plus per-item inventory resolution (service-layer, fail-open)
- `activePayableContext(int $tenantId, int $userId): array` — **`CartContextInterface`**, the checkout tender snapshot consumed by Wallet: recalculates, then returns `{cart_id, currency_id, payable_remainder}` where the remainder is `grand_total − loyalty adjustment − gift-card applications`, clamped at `0.00`
- `clearAfterCheckout(Cart $cart): void` — empties lines and zeroes totals/tenders; called by `CheckoutService` **inside** the placement transaction so a rollback restores the cart
- `list(Cart $cart): Cart` — lazy expiry-reset on read

## Cart Total Calculation

```
subtotal       = sum of line bases before discount, excluding included tax
discount_total = line discounts + merchandise coupon allocation
tax_total      = sum of line tax after allocated coupon discounts
shipping_total = selected method rate - shipping coupon allocation
grand_total    = subtotal - discount_total + tax_total + shipping_total
```

Cart mutations and checkout share the same calculator. For each delivery
option, `POST /cart/shipping-estimate` returns the raw `cost` and its computed
`quote`, including the two coupon amounts, the payable before tenders and
`revision`. Clients can echo that revision at checkout to reject price changes.

The storefront’s display quote resolves the same merchandise unit price for
the same variant, buyer, quantity, and currency. The Pricing-facing currency
adapter reads an existing cart without creating or recalculating it. Display
currency conversion leaves the cart payment currency in place. Only the cart
and checkout calculate cart promotions, coupons, taxes, shipping, and tenders.

## API Endpoints

When the store pauses new purchases, attempts to add items or increase
quantities return HTTP 422 with `errors.code = new_purchases_unavailable`.
Repeat-order additions use the same code. Buyers can still read their cart,
decrease quantities and remove items.

All endpoints require the `X-Tenant-Id` header to resolve the storefront tenant (Constitution Principle I — tenant context comes from resolved context, never from the request body or query parameters). A missing tenant context returns 422 with the standard envelope on every action.

```
GET     /api/user/v1/cart                          index — view active cart
POST    /api/user/v1/cart/items                     store — add a variant
PUT     /api/user/v1/cart/items/{itemId}            update — update quantity (0 removes)
DELETE  /api/user/v1/cart/items/{itemId}            destroy — remove a line
POST    /api/user/v1/cart/coupon                   applyCoupon — apply coupon code
DELETE  /api/user/v1/cart/coupon                   removeCoupon — remove applied coupon
POST    /api/user/v1/cart/shipping-estimate        shippingEstimate — estimate shipping
POST    /api/user/v1/cart/gift-cards               applyGiftCard — attach a gift card
DELETE  /api/user/v1/cart/gift-cards/{applicationId}  removeGiftCard — detach a gift card
POST    /api/user/v1/cart/loyalty-redemption/preview  previewLoyalty — preview a points redemption (throttled)
PUT     /api/user/v1/cart/loyalty-redemption       applyLoyalty — reserve a points redemption (throttled; idempotency_key + policy_checksum required)
DELETE  /api/user/v1/cart/loyalty-redemption       removeLoyalty — release the redemption
```

- Adding a variant belonging to a different tenant's product returns **404**
  ("cart item not found" — same resolution as Wishlist's `044` audit).
- A legacy cross-tenant line already in the cart is still shown in `GET /cart`
  with `is_available: false` and `product-cross-tenant` in its `issues`.

## Business Rules

- Only authenticated users can have a cart — **no guest/session carts**. The guest-cart-via-token and guest→login merge flows described in earlier planning were never built and are not a gap.
- All items in a cart belong to the same tenant — **no cross-tenant mixing**. An added variant's `tenant_id` (and its product's `tenant_id`) must equal the cart's tenant at add-time (404 otherwise) and at read-time (`is_available: false` + `product-cross-tenant`, still listed).
- Cart items reference `product_variants`, never parent products.
- `unit_price` snapshot at add-time; recalculated server-side via `PriceResolverInterface::forCart()` on every mutation.
- Cart expiry: configurable via `config('cart.expiry_days', 7)` (env `CART_EXPIRY_DAYS`). `ExpireCartsJob` scheduled every 15 minutes from `CartServiceProvider::boot()`. Lazy expiry-reset on read: expired cart items are cleared and `expires_at` refreshed.
- **A cart cannot be checked out if any item has quantity > available stock.** Enforced via the `insufficient-stock` issue code injected by `CartService::validate()` — the service layer resolves `InventoryServiceInterface` per item with eager-loaded relations (no N+1). `CartItem::issues()` provides static issue codes only (variant/product state, cross-tenant). Report-only — the buyer must adjust quantity via `PUT /cart/items/{id}`. The check fails open when the Inventory module is unbound or has no balance row.
- **Cart line cap:** `config('cart.max_items', 50)` (env `CART_MAX_ITEMS`) limits the number of distinct variant lines per cart. Enforced transactionally on new distinct lines only in `addItem()`; quantity bumps on existing variants are exempt.
- Server-authoritative pricing: `PriceResolverInterface::forCart()` runs the full Pricing pipeline on every add/update/remove/coupon mutation. Client-sent totals are ignored. `bcmath` (`bcadd`/`bcsub`/`bcdiv`) at scale 2 throughout `recalculate()`.
- Stock soft-clamping at add/update time via `clampQuantity()` — best-effort against `InventoryServiceInterface::getBalance()`.

## Scheduled Jobs

| Job | Schedule | Purpose |
|---|---|---|
| `ExpireCartsJob` | Every 15 minutes | Expire stale carts and clear their items |

## Database Tables

### `carts`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `user_id` | bigint unsigned | FK → users, cascade |
| `coupon_id` | bigint unsigned | nullable |
| `coupon_code` | varchar | nullable |
| `coupon_discount` | decimal(10,2) | default `0` |
| `currency_id` | bigint unsigned | FK → currencies, restrict |
| `subtotal` | decimal(10,2) | default `0` |
| `discount_total` | decimal(10,2) | default `0` |
| `tax_total` | decimal(10,2) | default `0` |
| `shipping_total` | decimal(10,2) | default `0` |
| `grand_total` | decimal(10,2) | default `0` |
| `expires_at` | timestamp | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id, user_id)`

---

### `cart_items`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `cart_id` | bigint unsigned | FK → carts, cascade |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `variant_id` | bigint unsigned | soft reference (no FK — by design) |
| `quantity` | integer | default `1` |
| `unit_price` | decimal(10,2) | default `0` |
| `unit_discount` | decimal(10,2) | default `0` |
| `tax_amount` | decimal(10,2) | default `0` |
| `line_total` | decimal(10,2) | default `0` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Unique: `(cart_id, variant_id)`. Indexes: `INDEX(tenant_id, variant_id)`

## Dependencies

**Hard:** `Core`, `Tenant`, `User`, `Product`, `Pricing` (`PriceResolverInterface`), `Inventory` (`InventoryServiceInterface`), `Currency` (`CurrencyServiceInterface`)
**Optional contracts:** `CouponPriceResolverInterface`, `ShippingEstimatorInterface`, `GiftCardCheckoutInterface`, and `LoyaltyCheckoutInterface`.
**Consumers:** Invoice's `CheckoutService` (`validate()`, `clearAfterCheckout()`) and Wallet's checkout service (`CartContextInterface::activePayableContext()`).

## Cart — Business Feature Brief

### Problem & outcome

No cart, no checkout. Outcome: a persistent, server-priced cart per `(tenant, user)` holding price snapshots, re-validated on every mutation, feeding Order placement with trustworthy totals.

### Primary actors & permissions

| Actor | Guard | Capabilities | Data scope |
|-------|-------|--------------|------------|
| User | `auth:user-api` | Own cart CRUD, coupon attach, checkout prep | Own `(tenant, user)` cart |
| Guest | — | **Not built.** Guest cart is out of scope — `carts.user_id` is NOT NULL. | — |
| Tenant Admin | `auth:tenant-api` | Abandoned-cart report (**Phase 2**) | Own tenant |
| Vendor Admin | `auth:vendor-api` | None (cart is buyer-private) | — |

### User stories (MVP)

- As a **buyer**, I want cart line prices resolved server-side on every change, so that displayed totals are always chargeable.
  - Acceptance: every add/update/remove/coupon-apply triggers full `PriceResolverInterface::forCart()` recalculation; client-sent prices ignored by design.
- As a **buyer**, I want expired flash-sale or out-of-stock items flagged in-cart, so that checkout never fails silently.
  - Acceptance: cart GET returns per-line `issues[]` (codes: `variant-deleted`, `variant-inactive`, `product-inactive`, `product-cross-tenant`, `insufficient-stock`); checkout blocked until issues resolved.
- As a **buyer**, I want a clear error when the storefront tenant context is missing, so that I never see a server error while shopping.
  - Acceptance: all 7 endpoints return 422 with the standard envelope when `X-Tenant-Id` is absent.
- As a **buyer**, I want my cart to only contain products sold on the storefront I'm shopping on, so that I'm never charged for a product from the wrong store.
  - Acceptance: cross-tenant variant add → 404; legacy cross-tenant line → shown as unavailable.

### Marketplace-specific scenarios

- **Multi-vendor tenant** — one cart may hold lines from many vendors; the cart groups lines by vendor for shipping preview, foreshadowing the order split.
- **Vendor on multiple tenants** — carts are strictly tenant-scoped; no cross-tenant cart merging ever.

### Notifications & audit

Phase 2: abandoned-cart nudges (opt-in, throttled). No audit beyond timestamps; carts are mutable working state.

### KPIs / reports

Cart→order conversion, abandonment rate, average lines per cart, issue-block rate at checkout.

### Risks & edge cases

Price snapshot staleness between last mutation and placement (re-resolve at placement, diff-surface); concurrent mutations from two devices (last-write-wins per line, versioned cart etag Phase 2); coupon hoarding in long-lived carts (re-validate at checkout per Coupon rules — see coupon.md).

### Open decisions

1. ~~Cart TTL/expiry policy (days) and cleanup job cadence?~~ **Resolved** — `config('cart.expiry_days', 7)` (env `CART_EXPIRY_DAYS`), `ExpireCartsJob` scheduled every 15 minutes, plus lazy expiry-reset on read.
2. Reserve stock at add-to-cart (no) vs. at checkout initiation (recommended) — confirm with Inventory design. **Still open** (Inventory owns this decision).

## Tenancy Ownership (Feature 077)

Carts and cart items are `T`; expiry runs as platform fan-out plus tenant-scoped children.

## Store/Marketplace roadmap integration — 18 November 2026

The canonical commerce policy and versioned subscription entitlements now apply to new sales and capacity writes. Existing servicing and tenant-private records remain available under their existing permissions. See [Subscription and onboarding](subscription.md) for the implemented state machine, quota counts, exception recovery and test-only provider boundary.

### Repeat purchases and guest shipment tracking

Use `PUT cart/from-orders/{orderId}` to restore the quantities from a seller order to the current buyer's basket in that store. The transaction validates publication, current checkout-location inventory and active variants, applies current prices and rolls back if any requested addition is unavailable. Repeating the request keeps the larger existing line quantity.

Guest tracking uses the order number, original shipping phone, and a short-lived OTP scoped to guest tracking. Requests are rate limited. Customers with claimed purchases use their authenticated orders. See the storefront section of [the API reference](../api-reference.md).

### Bounded consent-aware reminder test pilot

Cart now owns the default-off recovery action facts, immutable episode ledger, tenant-aware scan/delivery jobs and reasoned operator retry. New signed-in cart writes are observed only while `CART_RECOVERY_ENABLED=true`; reads/recalculation do not create activity and existing carts are not backfilled. Delivery rechecks current tenant/purpose/channel consent, explicit SMS phone verification, store/account/local relationship, sales/maintenance/vendor/stock eligibility, current cart and later tenant order attempts. It never uses first-registration `users.tenant_id` as purchase ownership.

`GET /api/tenant/v1/cart-recovery` requires `cart-recovery.show`; `POST /api/tenant/v1/cart-recovery/{work}/retry` requires `cart-recovery.retry` and a 3–500-character reason. Wrong-tenant work is 404. A failed episode may be retried only within its original 24-hour deadline and three-attempt budget. Only the separately flagged local/testing Notification adapter can accept it; no live campaigns or conversion/revenue claims are implemented. See [the pilot contract and acceptance coverage](../planning/30-cart-recovery-test-pilot.md).

## Verified claim cohort proof — 19 November 2026

The existing OTP-proven guest claim now retains per-order guest-to-buyer proof immediately before purchase transfer or same-ID registration conversion. Reports uses only claims known before its UTC cutoff. A current mutable order owner is never historical proof. See [cohort contract](../planning/32-retained-customer-cohorts.md).

## Optional shopping measurement — development checkpoint, 19 November 2026

The forward-only funnel is a separate, default-off Storefront measurement feature;
see [its implementation and release boundaries](../planning/33-retained-shopping-funnel.md).
Cart does not reuse marketing permission, cart-recovery enablement or recently-viewed
session identifiers. A currently admitted tenant capability and matching actual
buyer/verified guest context are required for new optional observations.

`CartMeasurementReadInterface::snapshot(userId, tenantId)` reads the active owner's
cart and seller participation without creating a cart, recalculating totals or
changing tenders. Its repository checks explicit tenant and user predicates.

Real positive quantity changes are observed inside their cart transaction. Reads,
recalculation, unchanged/decreased quantities and removal do not manufacture add
stages. Reorder and verified guest-merge copying suppress derived add observations.
Successful guest merge or OTP claim can bind the existing capability to the verified
buyer; failed proof cannot bind it, and earlier purchases are not backfilled as views
or measured placements. Central signup origin remains unchanged.

Optional context/recorder failures disable measurement for the request and leave
essential shopping functional. Savepoints isolate ordinary optional SQL failures.
A native engine-aborted parent transaction is not swallowed: it reaches the bounded
whole-operation retry with measurement disabled. Existing recovery checks, pricing,
stock, guest authorization and commerce idempotency remain authoritative.
