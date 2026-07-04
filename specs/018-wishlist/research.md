# Research — Wishlist Module (018)

**Date**: 2026-07-04
**Status**: Complete — all unknowns resolved.

This document records the technical decisions that the spec left open or that
emerged during planning. Each entry lists the decision, the rationale, and the
alternatives that were rejected.

---

## R1. Where does the Wishlist resolve its `tenant_id`?

**Decision**: From the `X-Tenant-Id` request header, with a `tenant_id` query
parameter as a documented fallback. Never from the JSON body.

**Rationale**: Matches the existing FlashSale user-surface pattern
(`Modules/FlashSale/App/Http/Controllers/User/FlashSaleController.php` already
reads `$request->header('X-Tenant-Id') ?? $request->get('tenant_id')`). One
user may shop multiple tenants; the header identifies the storefront. This
satisfies Constitution Principle I (tenant context from resolved context, not
body) without inventing a new convention.

**Alternatives considered**:
- *From `User->tenant_id` column.* Rejected — a user can shop more than one
  tenant storefront; a single column breaks the per-`(tenant,user)` wishlist
  invariant.
- *From a JWT claim.* Viable long-term but no such claim is populated today;
  introducing it is out of scope and would touch the auth stack.

---

## R2. How is the singleton wishlist resolved per request?

**Decision**: `Wishlist::firstOrCreate(['tenant_id' => ..., 'user_id' => ...])`
inside the service, scoped by the authenticated user + resolved tenant. The
buyer never creates the wishlist explicitly — it materializes on first add and
on list (list returns an empty payload if no items yet).

**Rationale**: The `wishlists` table has `UNIQUE(tenant_id, user_id)`, so
`firstOrCreate` is race-safe at the DB layer. Idempotent resolution means the
"list" endpoint needs no prior "create" call — buyers just start adding.

**Alternatives considered**:
- *Lazy-create only on add, return 404 on empty list.* Rejected — adds a
  needless error state for the client; an empty list is a valid list.

---

## R3. How is the 200-item cap enforced safely under concurrency?

**Decision**: In `addItem`, before insert, run
`WishlistItem::where('wishlist_id', $id)->count() >= $max`. The DB
`UNIQUE(wishlist_id, variant_id)` already prevents duplicate rows; the count
check guards the cap. Reject with a 422 + localized message when at/over cap.

**Rationale**: A precise `SELECT COUNT` then insert is sufficient at the
platform's current scale; the UNIQUE constraint absorbs the duplicate race.
Re-adding an existing variant short-circuits to 200 *before* the count check
(idempotent), so it never trips the cap.

**Alternatives considered**:
- *A trigger or a `CHECK` on a derived count.* Rejected — not portable, harder
  to reason about, and the cap is meant to be soft/configurable.
- *An advisory lock.* Over-engineered for MVP.

---

## R4. What does the Cart port interface look like (the move-to-cart dependency)?

**Decision**: Ship a new `Modules\Cart\App\Contracts\CartServiceInterface`:

```php
interface CartServiceInterface
{
    public function getOrCreateForUser(int $userId, int $tenantId): Cart;
    public function addItem(Cart $cart, int $variantId, int $qty = 1): CartItem; // CartItem returns mixed/Model until Cart ships
}
```

Wishlist type-hints this interface (constructor injection); the Cart module
provides a concrete binding later. **No Cart implementation is written in this
feature** — Wishlist's `WishlistService` depends on the abstraction only.

**Rationale**: Dependency Inversion (Principle II's "delegate to a Service
interface"). Cart is stubbed today, but Wishlist must not be blocked on it.
Defining the minimal port now lets Wishlist ship and lets Cart fill in the impl
without touching Wishlist again.

**Alternatives considered**:
- *Throw a "not implemented" stub inside Wishlist.* Rejected — violates module
  ownership; the port belongs to Cart.
- *Build the Cart module now.* Rejected — out of scope (separate feature, large).

**Note on return types**: `CartItem` doesn't exist as a model yet. The interface
returns `mixed` (documented as "the added cart item model") so Wishlist doesn't
import a class that doesn't exist. `Cart` *does* exist
(`Modules\Cart\App\Models\Cart`), so it's used as a concrete type hint.

---

## R5. How is "variant available" computed (the unavailable badge)?

**Decision** (per spec clarification Option A): an item is **available** iff the
variant row exists AND `variant.is_active = true` AND the variant's
`product.is_active = true`. Computed on the model as `WishlistItem::isAvailable(): bool`
by eager-loading `variant.product`. Items failing this are badged
`is_available = false` in the resource and **rejected on move-to-cart**.

**Rationale**: ProductVariant + Product are the only reliably queryable state
today. Inventory (stock) and Vendor (suspension) surfaces aren't complete; full
stock/vendor gating is layered in later without changing the resource contract
(only the predicate inside `isAvailable()` evolves).

**Alternatives considered**:
- *Full gate now (active + stock + vendor).* Rejected — couples to incomplete
  modules and risks false "unavailable" results.

---

## R6. Why does Wishlist not ship `config/acl.php` / `tenant_acl.php`?

**Decision**: Intentionally omit ACL config files. Wishlist is **buyer-private**:
the `auth:user-api` guard + `user_id` ownership check is the entire
authorization. There are no admin/tenant/vendor surfaces in MVP (Phase 2 per
spec). ACL keys would be dead config.

**Rationale**: Principle IV requires "a guard AND a permission check" — but the
permission check for a buyer's own resource is the ownership match
(`wishlist.user_id === auth()->id()`), which returns **404** on mismatch
(Principle I). This is the same posture as any "own-resource" user endpoint.
Adding `acl.php` with keys no route references would be cargo-culting.

**Alternatives considered**:
- *Ship empty ACL files for symmetry.* Rejected — misleading; implies surfaces
  that don't exist. When Phase 2 admin/tenant aggregate views land, the
  corresponding `acl.php`/`tenant_acl.php` ship *with* those routes.

---

## R7. How is the FlashSale listener bug fixed without breaking anything?

**Decision**:
1. Create `Modules/FlashSale/App/Listeners/BustFlashSaleEndedCache.php`
   (correct, plural `Listeners/` dir) with a body mirroring
   `BustFlashSaleStartedCache` — iterate the sale's products and leave a
   `// TODO: bust display price cache` comment, plus a notification stub.
2. Delete the stray `Modules/FlashSale/App/Listener/` directory (singular) and
   the empty file inside it.
3. `EventServiceProvider` already maps `FlashSaleEnded → BustFlashSaleEndedCache`
   under the plural namespace, so **no provider change is needed** — only the
   missing class is supplied and the wrong dir removed.

**Rationale**: Minimal, surgical. The bug was a path/typo error at creation
time; the fix restores the intended wiring. Verified against the existing
`BustFlashSaleStartedCache` for shape parity.

**Alternatives considered**:
- *Move the empty file instead of recreating.* Rejected — the file is empty
  (no body); a fresh, correct implementation is clearer than moving a blank file.

---

## R8. Does `WishlistItem` need an `is_active`/status enum column?

**Decision**: No. The documented schema has no status column on items, and the
spec's MVP needs are fully met by the computed `is_available` badge (R5). The
"tinyInteger + backed enum" rule therefore introduces **no enum class for
Wishlist** in this feature; it will be applied wherever a genuine status field
is later introduced.

**Rationale**: Don't add schema that has no behavior driving it. Constitution
Principle V favors additive, justified schema changes.

---

## R9. Eager-loading shape for the list endpoint (avoid N+1)

**Decision**: The list service resolves the wishlist with
`items.variant.product` (and variant media where available) eager-loaded in one
query: `Wishlist::with(['items.variant.product', 'items.variant.image'])->...`.

**Rationale**: Principle VII / spec perf goal — no per-item follow-up loads.
`variant_id` is a soft ref (no FK), so the eager load uses Eloquent's default
key matching; deleted variants simply yield `null` and are badged unavailable.

---

## Summary

All NEEDS CLARIFICATION markers resolved. No open research items remain. The
plan proceeds to Phase 1 design (`data-model.md`, `contracts/`, `quickstart.md`).
