# Wishlist Module

> **Status**: In Review
> **Phase**: Phase 3 — Shopping (P1, start of shopping phase)
> **Feature ID**: 018

## Overview

Gives each authenticated buyer a persistent, per-storefront saved-products list.
Buyers can save product variants they are interested in, view them across
sessions and devices, remove them, and move a saved variant straight into their
shopping cart. The same buyer gets an independent wishlist on each tenant
storefront they shop on, so the demand signal stays tenant-scoped and a buyer's
saved items are never lost when they switch devices.

## Clarifications

### Session 2026-07-04

- Q: Does move-to-cart let the buyer choose a quantity, and what's the resulting Cart port signature? → A: Always quantity = 1; Cart port `addItem(Cart $cart, int $variantId, int $qty = 1): CartItem` — buyers adjust quantity in the cart.
- Q: What's the source of truth for the "unavailable" badge in MVP? → A: ProductVariant + Product active state only (exists, variant.is_active, product.is_active); stock and vendor-suspension gating deferred.

## Actors

| Actor | Guard | Primary Goal |
|-------|-------|--------------|
| User (buyer) | `auth:user-api` | Save, view, remove, and move-to-cart product variants in their own per-tenant wishlist |
| Tenant Admin | `auth:tenant-api` | (Phase 2) Read aggregate wishlist counts per product for their tenant |
| Vendor Admin | `auth:vendor-api` | (Phase 2) Read aggregate counts on their own products within a tenant |

## User Stories

- As a **buyer**, I want my saved items to survive login sessions and devices, so that I never lose track of a product I care about.
- As a **buyer**, I want to save a product variant with one action, so that re-saving the same variant is not an error.
- As a **buyer**, I want to remove a saved variant, so that my list stays relevant.
- As a **buyer**, I want to move a saved variant into my cart, so that I can check out without searching for it again.
- As a **buyer**, I want unavailable variants (deleted / inactive / suspended vendor) to stay in my list but be clearly marked, so that I understand why I cannot buy them right now.
- As a **tenant admin**, I want (Phase 2) aggregate wishlist counts, so that I can spot high-demand products.

## Functional Requirements

### Wishlist lifecycle

**REQ-018-001**: Each authenticated buyer has at most one wishlist per tenant storefront.
- Acceptance: Saving the first item auto-creates the wishlist; the `(tenant, user)` pair is unique. A buyer shopping on a second tenant gets a separate, independent list.

**REQ-018-002**: A buyer can only ever see and act on their own wishlist for the current tenant.
- Acceptance: A request that targets another buyer's wishlist returns **404**, not 403. No buyer can read or mutate another buyer's list.

**REQ-018-003**: The wishlist is resolved from the resolved tenant context, never from the request body.
- Acceptance: Tenant is read from the storefront context (the `X-Tenant-Id` header, with documented fallback). A buyer never supplies `tenant_id` in the body to target another storefront.

### Items

**REQ-018-004**: A buyer can add a product variant to their wishlist.
- Acceptance: Adding succeeds for a valid, existing variant. Re-adding an already-saved variant is **idempotent — returns 200**, not an error.

**REQ-018-005**: A buyer can list their wishlist with enough detail to render each saved item.
- Acceptance: The list returns each saved variant together with its product and media in a single page, so the screen renders without per-item follow-up loads.

**REQ-018-006**: A buyer can remove a saved variant.
- Acceptance: After removal the variant no longer appears in the list. Removing a variant that is not saved returns 404.

**REQ-018-007**: A single variant appears at most once in a given wishlist.
- Acceptance: The `(wishlist, variant)` pair is unique; duplicates cannot be created even under concurrent requests.

### Move to cart

**REQ-018-008**: A buyer can move a saved variant from the wishlist into their cart.
- Acceptance: The variant is validated at that moment (variant exists, is active, and is in stock) before being added to the cart. On success the variant is removed from the wishlist and appears in the cart. An invalid/expired variant is reported as unavailable and **not** silently added. Move-to-cart always adds **quantity = 1**; buyers adjust quantity in the cart afterward.

**REQ-018-009**: Move-to-cart depends on a Cart service contract owned by the Cart module.
- Acceptance: Because the Cart module is not yet implemented, the Wishlist module consumes a Cart port interface (get-or-create the buyer's cart, add an item). The Cart module ships the interface now and fills in the implementation later. The port defines: `getOrCreateForUser($userId, $tenantId): Cart` and `addItem(Cart $cart, int $variantId, int $qty = 1): CartItem` — move-to-cart calls `addItem(..., qty: 1)`.

### Size & safety

**REQ-018-010**: A wishlist cannot grow without bound.
- Acceptance: Adding beyond a configurable maximum number of items (default **200**) is rejected with a clear error. The cap is configurable per deployment.

**REQ-018-011**: Saved items are kept even when the variant becomes unavailable.
- Acceptance: A variant that is deleted or deactivated stays in the list and is shown with an "unavailable" badge; it is excluded from move-to-cart. In MVP, "available" means the variant exists, the variant is active, and its product is active. Stock-level and vendor-suspension gating are deferred to a later phase (when Inventory/Vendor surfaces are ready); the badge today means "variant missing or inactive".

### FlashSale fix (piggyback, in-scope bug)

**REQ-018-012**: The existing FlashSale `FlashSaleEnded` event wiring must work end-to-end.
- Acceptance: The broken/empty `BustFlashSaleEndedCache` listener (currently in the wrong `App/Listener/` directory) is relocated to `App/Listeners/`, implemented to mirror the `Started` listener, and registered correctly. The stray directory is removed.

## Success Criteria

- A buyer can save, view, remove, and move-to-cart items entirely from the API in their current session.
- A buyer who logs in on a new device sees the exact same wishlist for a given storefront.
- Buyers on tenant A can never read or modify wishlists belonging to tenant B or to another buyer — those requests return 404.
- Re-saving an existing variant is a 200, never a 422.
- Adding the 201st item (under the default cap) is rejected; the cap is adjustable without code changes.
- The FlashSale `FlashSaleEnded` event fires its listener without a "class not found" error.

## Tenant Isolation Rules

- Every `wishlists` and `wishlist_items` row carries `tenant_id`, sourced exclusively from the resolved storefront context (X-Tenant-Id header), never from the request body.
- All queries are explicitly scoped `where('tenant_id', ...)` (no global tenant scope exists yet — Feature 001).
- The current buyer is enforced via `user_id` from the authenticated `user-api` guard; mismatched ownership returns **404, not 403**.
- `variant_id` is a soft reference (no foreign key) so that hard-deleted variants do not cascade-delete a buyer's saved history; they are rendered as "unavailable".
- There is no vendor scoping in MVP. Vendor/Admin aggregate views are Phase 2 and out of scope here.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| Wishlist | One record per `(tenant, user)` — the buyer's saved-list header for a storefront | Yes |
| WishlistItem | A saved product variant within a wishlist (`variant_id` soft-ref, no updated_at) | Yes |
| Cart (port) | Consumed via a Cart module interface for move-to-cart; not owned by Wishlist | Yes |

## Edge Cases

- Variant is hard-deleted after being saved: the soft ref survives; the item is shown as "unavailable" and rejected on move-to-cart.
- Variant's vendor is suspended in a multi-vendor tenant: the item is kept, badged "unavailable", and excluded from move-to-cart.
- Cart is expired at move-to-cart time: reported as a cart error; the item stays in the wishlist.
- Out-of-stock variant at move-to-cart time: reported as unavailable; item stays in the wishlist for the back-in-stock nudge later.
- Concurrent duplicate add of the same variant: the unique `(wishlist_id, variant_id)` constraint guarantees only one row; the API still returns 200.
- Wishlist at the item cap: the 201st distinct add is rejected with a clear message; re-adding an already-present item stays 200.

## Assumptions

- Tenant context for the user surface is delivered via the `X-Tenant-Id` header (matching the existing FlashSale user-surface pattern), with a documented fallback.
- The Cart module is not yet implemented; Wishlist depends only on a Cart **interface** (port) that the Cart module ships now. The port defines `getOrCreateForUser($userId, $tenantId): Cart` and `addItem(Cart $cart, int $variantId, int $qty = 1): CartItem`; move-to-cart calls it with `qty = 1`.
- The MVP item cap is **200**, configurable via the module's `config.php`.
- Back-in-stock notifications, price-drop alerts, guest wishlist merge, and shared/public wishlists are **Phase 2** and explicitly out of scope.
- No enum-typed columns are required for Wishlist in MVP (the documented schema has none). The "tinyInteger + backed enum" rule will be applied wherever a real status/enum field is introduced.
- Out-of-stock / vendor-suspended detection for the "unavailable" badge relies on reading the variant's active state and the vendor's state at list/move time. In MVP the badge is computed from ProductVariant + Product active state only (Option A); stock/vendor gating is layered in later.

## Dependencies

- **Requires**: Core, Tenant, User (auth), Product (variant existence/active state + media), Cart module interface (new port).
- **Enables**: Phase 2 back-in-stock notifications, price-drop alerts, guest-list merge on login, tenant/vendor aggregate wishlist reports, wishlist→cart conversion KPIs.
- **Piggyback fix**: FlashSale module (repair the `FlashSaleEnded` listener wiring).

## Out of Scope

- Back-in-stock / price-drop notifications (Phase 2 Notification topic).

- Back-in-stock / price-drop notifications (Phase 2 Notification topic).
- Guest wishlist and guest→user merge on login (Phase 2).
- Shared / public wishlists.
- Tenant Admin and Vendor Admin aggregate wishlist reports/views (Phase 2).
- Wishlist export/import.
- Cart module implementation — only the Cart **interface** needed for move-to-cart is introduced here; the Cart module body is a separate feature.
