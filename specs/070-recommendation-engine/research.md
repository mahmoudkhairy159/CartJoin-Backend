# Research: RecommendationEngine Module Implementation

> **Regenerated**: 2026-08-06, against the live scaffold and the now-implemented
> `Order` module. This file supersedes the prior research, whose central
> deferral rationale (described in R1) no longer holds.

## R1 — The doc's data sources now exist; build the full requirements set

**Decision**: Implement every rail `documentation/modules/recommendation-engine.md`
lists — related products (content similarity), frequently-bought-together
(order co-occurrence), recently viewed (Redis), tenant curation (pin/exclude),
cold-start category bestsellers, content-based personalization, and trending
(sales velocity). Defer **only** true ML / collaborative-filtering / embeddings,
which the doc marks P3 ("evaluate collaborative filtering ... once order volume
justifies it").

**Evidence**: The prior spec deferred FBT, personalized, cold-start, and
trending on the stated premise that *"Order (050) is specced but not
implemented in this rollout, so neither has real data to compute from yet."*
That premise is **false as of 2026-08-06**:

- `Modules/Order/App/Models/{Order,OrderItem}.php` — real models.
- `Modules/Order/Database/migrations/2026_06_20_190000_create_orders_table.php`
  with `status` (`pending`, `confirmed`, `processing`, `shipped`, `delivered`,
  `cancelled`, `refund_requested`, `refunded`) and `payment_status` (`pending`,
  `paid`, `failed`, `refunded`, `partial_refund`) DB enums.
- `Modules/Order/Database/migrations/2026_06_20_190100_create_order_items_table.php`
  with `tenant_id`, `order_id`, nullable `product_id`/`variant_id` soft refs,
  `quantity`, `unit_price`, `line_total`, indexed on `(tenant_id, variant_id)`.
- `OrderService`, `CheckoutService`, `OrderItemRepository`, and
  `Modules/Order/tests/Feature/CheckoutServiceTest.php`.

The doc's own Business Feature Brief defines the MVP as: *"co-occurrence
'bought together' from order history — acceptance: recommendations never
include unpublished/out-of-stock/suspended-vendor items."* That data source
is now real, so the deferral is invalid and the rewrite covers the full
requirement set.

**Rationale**: Keeping the deferral would ship a module that contradicts its
own documentation's MVP. The only genuine remaining P3 item is ML/CF, which
the doc explicitly gates behind future order volume; everything the doc
describes as rules-based and cacheable is buildable now.

## R2 — Public access for browse rails; auth only where identity is required

**Decision**: `related`, `frequently-bought-together`, `trending`, the
recently-viewed read, and the two track beacons are **public** (no
`auth:user-api`). Only `personalized` requires `auth:user-api`.

**Evidence**: Doc's Actors table: *"Guest / User | `public` | Sees rails on
product/cart pages."* The existing scaffold route
(`Modules/RecommendationEngine/routes/user-api.php`) wraps the whole file in
`->middleware('auth:user-api')`, which would break the primary storefront use
case for the majority of traffic (anonymous browsing).

**Rationale**: Storefront product/cart pages are browsed by guests far more
often than logged-in users. Identity is genuinely required only for
personalization (a taste profile needs an authenticated user); recently-viewed
works for guests via a session id (R5).

## R3 — Serve-time re-validation, never trust the snapshot alone

**Decision**: Every served candidate set (whether from a nightly-computed
`product_relations`/`recommendation_rankings` row, a tenant-curated pin, or a
Redis recently-viewed entry) is re-checked against the product's **live**
state before being returned.

**Evidence**: Doc's Rules: *"Precomputed relation rows are re-validated
against live product status at serve time (a nightly job's snapshot can go
stale within the day)"* and *"Never recommend inactive, unpublished,
out-of-policy, or unavailable products."*

**Rationale**: A nightly batch is, by definition, up to ~24 hours stale.
Serving a product that sold out, was unpublished, or whose vendor was
suspended hours after the job ran would violate the doc's own rules. This is
specified as a requirement, not optional hardening, and is the highest-value
correctness property in the spec (its acceptance test anchors the suite).

## R4 — Publishability has no single column; reuse `Product::published`

**Decision**: Serve-time eligibility uses `Modules\Product\App\Models\Product::scopePublished()`
verbatim rather than inventing an `is_recommendable` flag.

**Evidence**: `Modules/Product/App/Models/Product.php:109-129` defines
publishability as a compound condition: `status = ProductStatus::ACTIVE(2)`
**AND** `published_at` is non-null and in the past **AND**
`whereHas('variants', is_active=1 AND price > 0)`. There is **no** `is_active`,
`is_published`, `category_id`, or `approval` column on `products`.

**Rationale**: Reusing the producer's own scope keeps the recommendation
engine from drifting from the catalog's definition of "visible" (Constitution
Principle II — don't duplicate a producer's business rule). The eligibility
checker composes `published` with the two additional checks the doc requires
on top (vendor approval R6, exclusions, stock).

## R5 — Recently viewed stays in Redis, guest-aware via `X-Session-Id`

**Decision**: No DB table for recently-viewed; use Redis exactly as the doc
specifies (`tenant:{id}:user:{id}:recently_viewed`, capped, 30-day TTL).
For guests (no auth), key on `tenant:{id}:guest:{session}:recently_viewed`
where `session` is a client-supplied `X-Session-Id`.

**Evidence**: Doc's Key Entities: *"RecentlyViewed | Redis list (not a DB
table) | `tenant:{id}:user:{id}:recently_viewed`."* Doc's Actors table makes
the rail visible to the `public` actor.

**Rationale**: Recently-viewed is ephemeral, high-write, low-durability data —
a poor fit for a relational table, and the doc explicitly designs it as a
Redis list. `Modules/Cart` is auth-only (`A cart always belongs to an
authenticated user (no guest/session carts)`, cart migration comment), so the
engine cannot piggyback on cart identity for anonymous users; the
`X-Session-Id` header is the established guest-identifier fallback. Keys are
namespaced per `(tenant, user|session)` so no cross-tenant signal leakage
occurs (doc: *"User personalization uses tenant-local behavior only"*).

## R6 — Two-layer vendor gating

**Decision**: A vendor product is recommendable only if **both** layers pass:
`vendors.is_active = 1` (global) **and** a `tenant_vendors` row for
`(tenant_id, vendor_id)` with `status = 2` (`TenantVendorStatus::APPROVED`).

**Evidence**: `Modules/Vendor/Database/migrations/2026_06_20_040000_create_vendors_table.php`
(`is_active` tinyInt) and `Modules/Vendor/Database/migrations/2026_06_20_040400_create_tenant_vendors_table.php`
(`status` tinyInt, unique `(tenant_id, vendor_id)`).
`Modules/Vendor/App/Enums/TenantVendorStatus.php`:
`PENDING=1, APPROVED=2, SUSPENDED=3, REJECTED=4`. Doc's Rules: *"Vendor
visibility and approval status are checked before recommending vendor
products."*

**Rationale**: A single global `is_active` flag would let a vendor who is
suspended in tenant A still be recommended there. A single per-tenant check
would miss a globally-deactivated vendor. The doc's "approval status" is the
per-tenant `tenant_vendors` row; the global `vendors.is_active` is the
platform-level kill switch. Both must pass.

## R7 — Inventory decoupled via an optional `StockResolverInterface` port

**Decision**: Add a `StockResolverInterface` contract in this module (a tiny
port: "given product id + tenant id, return available-for-sale qty or a
boolean is-in-stock / backorder-enabled"). Bind it in
`RecommendationEngineServiceProvider` inside a
`try { $this->app->bind(...) } catch (BindingResolutionException) {}` guard.
If `Modules/Inventory` exposes a matching implementation, bind it; otherwise
the stock leg of eligibility is skipped (publishability still applies).

**Evidence**: There is **no `stock` column on `product_variants`**; stock
lives in `Modules/Inventory`. `Modules/Order/App/Providers/OrderServiceProvider.php`
already uses the same `try/catch BindingResolutionException` pattern to bind
cross-module optional contracts, establishing the precedent for depending on
a sibling without hard-coupling.

**Rationale**: Constitution Principle II keeps modules from reaching into each
other's internals. An optional port lets the eligibility checker honor stock
when `Inventory` is present without forcing a hard dependency or inventing a
duplicate stock column. The doc's "zero-stock unless backorder-enabled" rule
(Rules) is satisfied when the resolver is bound and safely degraded when it
is not.

## R8 — Content-based personalization within one tenant; no cross-tenant leakage

**Decision**: `personalized()` builds a taste profile from the authenticated
user's own **tenant** order history (`order_items` → `products` → categories/
brands) and recommends publishable products in those categories/brands that
the user has not yet purchased, scored by tenant popularity. Cold-start (no
orders) falls back to bestsellers in the user's recently-viewed categories,
else tenant trending. No collaborative filtering in this pass.

**Evidence**: Doc's Rules: *"User personalization uses tenant-local behavior
only — no cross-tenant signal leakage"* and TODO: *"evaluate collaborative
filtering (P3, post-MVP) once order volume justifies it."* The `order_items`
data source is tenant-scoped (`tenant_id` column + index).

**Rationale**: True CF/embeddings are explicitly P3. A content-based profile
from the user's own orders is buildable now, respects tenant isolation
absolutely (their own tenant's orders only), and gives a meaningful
personalized rail immediately — which the prior spec left perpetually
"unavailable" on a now-invalid premise.

## R9 — Reference siblings are Banner and Order (NOT Review)

**Decision**: Cite `Modules/Banner` for the cleanest CRUD vertical
(controller/ACL form-request/resource/service-repo/route file) and
`Modules/Order` for Service/Repository/transaction/enum depth and the
`order_items` schema the FBT/trending jobs read. Cite `Dashboard`/`Settings`
for the `Cache::remember` pattern. Do **not** cite `Review`.

**Evidence**: `Modules/Review` is a bare stub — empty models, a
view-returning controller, `.gitkeep` request dirs, no Services/Repositories/
Contracts/Enums/Form Requests. The prior spec cited it as a pattern reference,
which would have led the implementer to copy non-existent patterns.

**Rationale**: An implementation plan must point at code that actually
exemplifies each convention; `Review` exemplifies none of them today.
