# Wishlist Module Audit

> **Status**: Draft
> **Spec Type**: AUDIT
> **Phase**: Shopping phase (per `documentation/ecommerce-roadmap.md`)
> **Feature ID**: 044
> **Module**: `Modules/Wishlist/`

## Overview

Wishlist lets a buyer save product variants to a persistent, per-tenant list that
survives sessions and devices, and move saved items into their cart. This audit
verifies the module's real, already-built implementation against
`documentation/modules/wishlist.md`, the constitution, and its sibling module
`Cart` (same tier, same tenant-resolution pattern) — and specs the fixes needed
to close the gaps found.

## Problem / Current State

`Modules/Wishlist/` is **fully implemented**, not scaffolded — the status note in
`documentation/modules/wishlist.md` ("Scaffolded — stubs") is stale and should be
corrected as part of this spec's documentation follow-up.

What exists today:
- **Models**: `Wishlist` (`tenant_id`, `user_id`, unique pair) and `WishlistItem`
  (`wishlist_id`, `tenant_id`, `variant_id`, `added_at`-only timestamps, unique
  `(wishlist_id, variant_id)`), both `Filterable`.
- **Service/Repository/Contract layer**: `WishlistServiceInterface` →
  `WishlistService` (extends `BaseService`), backed by `WishlistRepository` and
  `WishlistItemRepository` (both extend `CustomBaseRepository`). Bound in
  `WishlistServiceProvider::registerServices()`.
- **User-guard controller**: `WishlistController` (`auth:user-api`) with
  `index`, `store`, `destroy`, `moveToCart`, routed via `user-api.php`.
- **Cross-module contract**: `moveToCart()` resolves `CartServiceInterface` lazily
  via the container (not a direct Eloquent import) — correctly mirrors the
  FlashSale/Coupon precedent for module-first layering (constitution Principle II).
- **Business rules already correctly implemented**: idempotent add (200 vs 201),
  a `DB::transaction`-wrapped item-cap check (`wishlist.max_items`, default 200 —
  this resolves the doc's "Open decision #2"), `UNIQUE` constraints doing
  duplicate-absorption, soft-referenced `variant_id` (no FK, by design, so a
  hard-deleted variant doesn't cascade-delete the saved item), and eager-loaded
  `items.variant.product` + `items.variant.image` on `list()` to avoid N+1.
- **No Admin/Tenant/Vendor controllers or routes** — only `.gitkeep` placeholders
  exist in those `Http/Controllers` and `Http/Requests` directories, and there is
  no `acl.php`/`tenant_acl.php`/`vendor_acl.php`. Cross-checked against
  `documentation/modules/wishlist.md`: aggregate wishlist-count reporting for
  Tenant Admin/Vendor Admin is explicitly **Phase 2**, not MVP scope — so this
  absence is correct today, not a gap.

Confirmed defects, found by reading the code against the sibling `Cart` module
(same tier, same `X-Tenant-Id`-header tenant-resolution pattern) and against
`Product`'s tenant-scoped catalog model:

1. **Missing-tenant-header crashes three of four endpoints.**
   `WishlistController::resolveTenantId()` returns `?int` (null when the
   `X-Tenant-Id` header/`tenant_id` query param is absent or unparseable).
   `index()` explicitly checks for `null` and returns a clean 422. `store()`,
   `destroy()`, and `moveToCart()` do **not** — they call `resolveWishlist()`,
   which calls `getOrCreateForUser(int $userId, int $tenantId)` (non-nullable
   `int` parameter) with `null`. This throws an uncaught `TypeError` (`TypeError`
   extends `Error`, not `Exception` — the controller's `catch (Exception $e)`
   blocks do not catch it), producing a raw framework 500 instead of the
   project's standard error envelope. Sibling module `Cart`'s
   `CartController` checks `$tenantId === null` before **every** action
   (`index`, `store`, `update`, `destroy`) — this is the direct fix precedent.

2. **No cross-tenant catalog check on the saved variant.** `StoreWishlistItemRequest`
   validates only `exists:product_variants,id` (the variant exists *anywhere*).
   Neither the FormRequest nor `WishlistService::addItem()` verifies that the
   variant's parent `Product.tenant_id` matches the wishlist's resolved tenant.
   `Product` is itself tenant-owned (`tenant_id` on the `products` table per
   `Modules/Product/App/Models/Product.php`), so nothing stops a buyer's
   tenant-A wishlist from holding a tenant-B variant — and
   `WishlistItem::isAvailable()` only checks `is_active` flags, not tenant
   ownership, so `moveToCart()` would successfully push a foreign-tenant
   product into the buyer's tenant-A cart. Cart has no identical FormRequest
   check either, but it is implicitly protected because `CartService`'s stock
   check calls `InventoryService::getBalance($variantId, $tenantId)`, which is
   itself tenant-scoped and returns 0 for a variant with no tenant-A inventory
   row. Wishlist has no equivalent tenant-scoped check anywhere in its add or
   move-to-cart path.

3. **Three Provider files are missing `declare(strict_types=1);`**:
   `WishlistServiceProvider.php`, `RouteServiceProvider.php`,
   `EventServiceProvider.php` (constitution: strict types mandatory in all PHP
   files). Every other file in the module has it. Lower severity than 1–2 —
   likely inherited unmodified from the module scaffold template — but still a
   confirmed, fixable gap.

## Outcome

All four User-guard Wishlist endpoints return the project's standard error
envelope (never a raw framework exception) when tenant context is missing, a
saved/moved variant is always verified to belong to the resolved tenant's
catalog before it can be added or moved to cart, and every PHP file in the
module declares strict types.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| User (buyer) | `user-api` | List/add/remove wishlist items, move item to cart | Own `(tenant_id, user_id)` wishlist |

## User Stories

- As a **buyer**, I want a missing or invalid tenant context to give me a clear
  error on every wishlist action (not just viewing my list), so that the API
  never returns an unexplained server error.
- As a **buyer**, I want my wishlist to only ever contain products actually
  sold on the tenant storefront I'm shopping on, so that I can't accidentally
  move a foreign-tenant's product into my cart.

## Functional Requirements

### Tenant-context error handling

**REQ-044-001**: Every Wishlist endpoint (list, add, remove, move-to-cart) returns
a clean validation error, not a server error, when the tenant context cannot be
resolved.
- Acceptance: Calling `POST /api/user/v1/wishlist/items`, `DELETE
  /api/user/v1/wishlist/items/{variantId}`, or `POST
  /api/user/v1/wishlist/items/{variantId}/move-to-cart` with no `X-Tenant-Id`
  header (and no `tenant_id` query fallback) returns a 422 with the standard
  response envelope, matching `index()`'s existing behavior.

### Cross-tenant catalog integrity

**REQ-044-002**: A variant can only be added to, or moved to cart from, a
wishlist whose tenant matches the variant's own product's tenant.
- Acceptance: Attempting to add a variant belonging to a different tenant's
  product returns a **404** (treated as "variant not found," matching the
  constitution's cross-tenant-lookup convention and this module's existing
  `WishlistItemNotFoundException` pattern — not a 422 validation error); an
  existing wishlist item referencing a foreign-tenant variant (e.g. due to
  historical data) is treated as unavailable by `isAvailable()`, still shown
  in the list response badged "unavailable" (consistent with the existing
  inactive-variant/out-of-stock badge behavior — not silently hidden), and
  cannot be moved to cart.

### Engineering hygiene

**REQ-044-003**: Every PHP file in the Wishlist module declares
`declare(strict_types=1);` per the constitution's mandatory rule.
- Acceptance: `WishlistServiceProvider.php`, `RouteServiceProvider.php`, and
  `EventServiceProvider.php` each carry the declaration; a repo-wide grep for
  `Modules/Wishlist/App/**/*.php` missing the declaration returns nothing.

## Compliance Gaps

| Gap | Source | Severity |
|---|---|---|
| `store`/`destroy`/`moveToCart` let a missing tenant header raise an uncaught `TypeError` (raw 500) instead of the standard error envelope, unlike sibling `Cart` and unlike Wishlist's own `index()` | Constitution (response-envelope convention); `Cart` sibling precedent | High |
| No check that a saved/moved variant's product belongs to the resolved tenant — cross-tenant product can enter a wishlist and be moved into the wrong-tenant cart | Constitution Principle I (tenant isolation); `multitenancy.md` | High |
| `WishlistServiceProvider.php`, `RouteServiceProvider.php`, `EventServiceProvider.php` missing `declare(strict_types=1);` | Constitution (strict types mandatory) | Medium |
| `documentation/modules/wishlist.md` status banner still says "Scaffolded — stubs"; module is fully implemented | Documentation drift | Low |

## Success Criteria

- Missing tenant context on any of the 4 wishlist endpoints returns the same
  clean 422 envelope, with zero raw framework exceptions surfaced to the client.
- A wishlist can never contain, list as available, or move-to-cart a variant
  whose product belongs to a different tenant than the wishlist itself.
- 100% of Wishlist module PHP files declare strict types.

## Tenant Isolation Rules

- `wishlists` and `wishlist_items` are scoped to a single tenant
  (`UNIQUE(tenant_id, user_id)` / tenant column on both tables); invisible to
  other tenants' users by construction (foreign `user_id`/`wishlist_id`
  ownership plus tenant column).
- `tenant_id` is resolved from the `X-Tenant-Id` header (or `tenant_id` query
  fallback) inside the controller — never from the request body. This part is
  already correct; this audit only closes the gap where a *missing* value isn't
  handled uniformly.
- New rule this audit adds: a saved variant's own tenant (via
  `variant.product.tenant_id`) must match the wishlist's tenant at add-time and
  at move-to-cart time — closing the cross-tenant catalog gap.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| `Wishlist` | One per `(tenant_id, user_id)` | Yes |
| `WishlistItem` | Soft-referenced saved variant within a wishlist | Yes (own `tenant_id` column, plus must match variant's product tenant per REQ-044-002) |

## Reference Modules

- `Cart` — tenant-context null-check pattern to copy into `store`/`destroy`/`moveToCart`; `InventoryService::getBalance($variantId, $tenantId)` as the model for a tenant-scoped variant check.
- `Product` — source of truth for `tenant_id` ownership on the catalog side (`products.tenant_id`).

## Documentation Sources

- `documentation/modules/wishlist.md`
- `documentation/multitenancy.md`
- `documentation/business-rules.md` (Wishlist section)
- `documentation/api-reference.md` (User-guard wishlist endpoints)
- `.specify/memory/constitution.md`

## Edge Cases

- Variant exists but its product has since moved/been reassigned to a different tenant (e.g. vendor re-onboarding) — an existing wishlist item becomes cross-tenant after the fact; REQ-044-002's `isAvailable()` extension must catch this retroactively, not only at add-time.
- `X-Tenant-Id` header present but non-numeric/garbage — already coerced via `(int)` cast today; out of scope to change, only the null case is being fixed.

## Assumptions

- The fix for REQ-044-002 checks `variant.product.tenant_id === wishlist.tenant_id`; it does not need to also verify vendor-tenant `approved` status (that's a Vendor/Product-surface concern, not Wishlist's — a suspended vendor's items are already handled via the existing `is_active` cascade in `isAvailable()`).
- No new migration is needed — both fixes are service/controller-layer logic changes, not schema changes.

## Dependencies

- **Requires**: `Product` (035, already audited — supplies `tenant_id` ownership fact used by REQ-044-002), `Cart` (audited in this same tier, 045-cart-audit — supplies the null-tenant-check precedent).
- **Enables**: Phase 2 wishlist reporting work (Tenant/Vendor aggregate counts) can build on a Wishlist module confirmed free of cross-tenant data leakage.

## Out of Scope

- Admin/Tenant/Vendor aggregate wishlist-count endpoints (Phase 2 per docs — not a gap in this audit).
- Back-in-stock notifications, price-drop alerts, guest wishlist merge-on-login, shared/public wishlists (all explicitly Phase 2+ in `documentation/modules/wishlist.md`).
- Raising or changing the `wishlist.max_items` cap value.

## Clarifications

### Session 2026-07-09

- Q: For REQ-044-002, when a buyer tries to add a variant whose product belongs to a different tenant, what HTTP status should the API return? → A: 404 — treat as "variant not found" (matches the constitution's cross-tenant-lookup convention and this module's existing `WishlistItemNotFoundException` pattern)
- Q: Should an already-saved wishlist item that turns out to reference a cross-tenant variant (e.g. legacy data) still appear in the listing, badged unavailable, or be hidden entirely? → A: Show it in the list, badged "unavailable" — consistent with the existing inactive-variant/out-of-stock badge behavior
