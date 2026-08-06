# RecommendationEngine Module — Implementation

> **Status**: Rewritten 2026-08-06 (was Draft; the prior spec's deferral
> rationale was invalidated — see Problem / Current State).
> **Spec Type**: IMPLEMENT
> **Phase**: Discovery, Growth, Storefront (Tier 10, per `specs/SPEC-KIT-BACKLOG.md`)
> **Feature ID**: 070
> **Module**: `Modules/RecommendationEngine/`

## Overview

RecommendationEngine provides the product recommendation rails described in
`documentation/modules/recommendation-engine.md`: related products (content
similarity), frequently bought together (order co-occurrence), recently viewed
(Redis), tenant-curated placements (pin/exclude), cold-start category
bestsellers, content-based personalized picks, and trending (sales velocity).
The first version is rules-based and cacheable, with a hard serve-time
re-validation guarantee. ML / collaborative filtering / embeddings are the only
items deferred (doc P3).

## Problem / Current State

`Modules/RecommendationEngine/` is a 100% scaffold: zero migrations, zero
Contracts/Services/Repositories/Enums. `admin-api.php`/`vendor-api.php` are
correctly empty — the doc's own Actors table gives Vendor Admin "None"
capability (a fairness rule against pay-for-placement).

**The prior spec's deferral premise is false.** It deferred
frequently-bought-together, personalized, cold-start bestsellers, and trending
on the stated basis that *"Order (050) is specced but not implemented in this
rollout, so neither has real data to compute from yet."* As of 2026-08-06,
**`Modules/Order` is fully implemented** — real `Order`/`OrderItem` models,
seven migrations (`orders` with `status`+`payment_status` enums; `order_items`
with `tenant_id`, nullable `product_id`/`variant_id` soft refs, `quantity`),
`OrderService`/`CheckoutService`/`OrderItemRepository`, and feature tests. The
doc's own MVP (*"co-occurrence 'bought together' from order history"*) now has
its data source, so this rewrite covers the full requirement set and defers
**only** the doc's explicitly-P3 ML/CF work.

**The stub gates everything behind auth incorrectly.** The current
`user-api.php` wraps the whole file in `auth:user-api`, but the doc's Actors
table lists "Guest / User | `public`" — browse rails on product/cart pages must
be visible without login; only personalized picks genuinely requires auth.

**Reference-module drift.** The prior spec cited `Modules/Review` as a pattern
reference, but `Review` is a bare stub (no Services/Repositories/Contracts/
Enums/Form Requests). This spec cites `Banner` (cleanest CRUD vertical) and
`Order` (Service/Repo/transaction/enum depth) instead.

**Schema facts the implementation must encode correctly** (the prior
data-model assumed columns that do not exist):
- `products` has **no** `category_id`, `is_published`, or `approval` column.
  Publishability is the compound `Product::scopePublished()`: `status = ACTIVE(2)`
  AND `published_at <= now()` AND ≥1 active variant with `price > 0`.
- Categories are **many-to-many** via the `product_category` pivot (with an
  `is_primary` flag), not a column.
- Vendor approval is **two-layer**: `vendors.is_active = 1` **and**
  `tenant_vendors.status = 2 (APPROVED)` for the `(tenant_id, vendor_id)` pair.
- `order_items` uses `variant_id`/`quantity` (not `product_variant_id`/`qty`),
  has `tenant_id`, **no** `vendor_id`, and nullable soft-ref product/variant
  columns (no FK).
- There is **no stock column** on `product_variants`; stock lives in
  `Modules/Inventory` and is reached via an optional port (research.md R7).

## Outcome

`Modules/RecommendationEngine` gains four migrations (`product_relations`,
`recommendation_exclusions`, `recommendation_rankings`, `recommendation_metrics`),
four backed enums, a full Contract/Service/Repository stack, an
`RecommendationEligibilityChecker` that re-validates every candidate against
live product/vendor/stock status at serve time, Redis-backed recently-viewed
(guest-aware), and four nightly jobs (`RelatedProductsJob`,
`FrequentlyBoughtTogetherJob`, `TrendingJob`, `BestsellersJob`) plus one queued
telemetry job (`RecordRecommendationImpressionJob`). Tenant curation
(pin/exclude/placement) overrides computed scores. All seven rails are served
across public/User/Tenant surfaces. ML/CF remains deferred per the doc's P3
note.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Guest/Customer | public / `user-api` | Related, FBT, recently-viewed, trending, track beacons; personalized requires auth | One tenant, published/approved items only |
| Customer (auth) | `auth:user-api` | All of the above + personalized picks from own order history | Own tenant, own orders |
| Tenant Admin | `tenant-api` | Pin/exclude products per placement, view rail performance | Own tenant |

Vendor Admin has **no** capability — confirmed correct per the doc's own
Actors table (organic placement only, fairness rule).

## User Stories

- **US1 — Related Products**: As a **Guest**, I want to see related products on
  a product page without logging in, so discovery doesn't require an account.
- **US2 — Recently Viewed**: As a **Customer/Guest**, I want my recently-viewed
  list to persist across a session without cluttering my account data
  permanently, so it's useful but not a privacy liability.
- **US3 — Tenant Curation**: As a **Tenant Admin**, I want to pin or exclude
  specific products from a rail, so I control merchandising even before any
  ML-driven personalization exists.
- **US4 — Frequently Bought Together**: As a **Customer**, I want a "bought
  together" rail derived from real order co-occurrence, so I can complete my
  purchase with items other buyers chose.
- **US5 — Trending**: As a **Customer**, I want a trending rail reflecting
  recent sales velocity, so I can discover what's popular in this store now.
- **US6 — Cold-start Bestsellers**: As a **Customer** (or new buyer), I want a
  bestsellers fallback when there's no personal signal, so the store still
  surfaces relevant top sellers.
- **US7 — Personalized**: As a **logged-in Customer**, I want picks based on my
  own purchase history in this store, without my activity in other stores
  leaking in, so personalization respects my privacy and tenant boundaries.
- **Cross-cutting**: As a **Customer**, I want a recommendation to never show
  me an out-of-stock, unpublished, or suspended-vendor item, even if it was
  valid when the nightly job last ran.

## Functional Requirements

### Serve-Time Re-Validation (the central correctness rule)

**REQ-070-001**: Every served candidate — whether from a nightly `product_relations`
or `recommendation_rankings` row, a tenant-curated pin, a Redis recently-viewed
entry, or a personalized score — is passed through `RecommendationEligibilityChecker`,
which re-validates **live** state on each serve (including cache hits):
1. `Product::published` scope (status ACTIVE + `published_at` past + ≥1 active
   variant with `price > 0`);
2. vendor approved in this tenant (`vendors.is_active = 1` **and**
   `tenant_vendors.status = 2` for the `(tenant_id, vendor_id)` pair);
3. not present in `recommendation_exclusions` for the relevant scope (or `all`);
4. in-stock **unless** backorder-enabled, resolved via the optional
   `StockResolverInterface` (skipped when the port is unbound).
- **Acceptance**: A product that was in-stock/approved when the nightly job ran
  but has since sold out / been unpublished / had its vendor suspended never
  appears in a served response, even though its precomputed row still exists.

### Related Products (Content Similarity)

**REQ-070-002**: `RelatedProductsJob` (nightly, per tenant) computes
content-similarity scores between products — shared categories (weighted high,
primary category highest) plus shared `attribute_values` reached through
`product_variant_attributes` — and writes top-N `product_relations`
(`type = similar`), replacing the prior tenant/type set wholesale.
`RecommendationServiceInterface::forProduct()` reads these rows, applies
REQ-070-001, applies the tenant's curated pins for the requested placement,
dedupes, and returns the rail.
- **Acceptance**: A product in the same primary category as the subject appears
  with a higher score than one sharing only a non-primary category; an excluded
  product never appears; an unpublished pinned product never appears.

### Frequently Bought Together (Order Co-Occurrence)

**REQ-070-003**: `FrequentlyBoughtTogetherJob` (nightly, per tenant) mines
co-occurrence from `order_items` joined to `orders` where
`status ∈ {confirmed, processing, shipped, delivered}` and
`payment_status = 'paid'`, scoped `tenant_id`, and writes top-N
`product_relations` (`type = frequently_bought`). `RecommendationServiceInterface::frequentlyBoughtTogether()`
reads these rows and applies REQ-070-001.
- **Acceptance**: Given fixture orders, the rail returns products that
  co-occur with the subject in paid confirmed orders; an out-of-stock
  co-occurring product is filtered at serve time; an excluded (`scope = fbt`)
  product never appears.

### Recently Viewed (Redis, Guest-Aware)

**REQ-070-004**: A product-detail view (via `POST /products/{id}/track-view`)
queues `recordView()`, which pushes the product id onto a capped, deduped Redis
list keyed `tenant:{id}:user:{id}:recently_viewed` (auth) or
`tenant:{id}:guest:{session}:recently_viewed` (guest, `X-Session-Id`), with a
30-day TTL refreshed on each push. `RecommendationServiceInterface::recentlyViewed()`
reads the list and applies REQ-070-001.
- **Acceptance**: Viewing the same product twice doesn't duplicate it; the list
  never exceeds its configured cap; an entry disappears after 30 days of
  inactivity; a guest (no auth) still gets a working list scoped to their
  session and tenant; no key is shared across tenants.

### Tenant Curation

**REQ-070-005**: A Tenant Admin can pin (`product_relations` `type = curated`,
optional `placement` + `sort_order`) or exclude
(`recommendation_exclusions`, scoped `all`/`similar`/`fbt`/`personalized`/`trending`)
specific products. Exclusions override computed scores; pins are inserted at
their placement and ordering. Both are still subject to REQ-070-001 at serve
time (an unpublished pinned product is never served).
- **Acceptance**: Excluding a product from `similar` removes it from related
  rails but not from `trending` (unless also excluded there); a pinned product
  appears ahead of higher-scored computed candidates; a later-unpublished pin
  disappears from the served rail.

### Trending (Sales Velocity)

**REQ-070-006**: `TrendingJob` (nightly, per tenant) computes a sales-velocity
score over a rolling window from `order_items` (recent sales weighted higher)
and writes `recommendation_rankings` (`rail = trending`). `RecommendationServiceInterface::trending()`
reads the ranking, applies REQ-070-001, and returns the rail.
- **Acceptance**: A product with a burst of recent sales ranks above one with
  the same total volume spread over the whole window; an excluded
  (`scope = trending`) product never appears.

### Cold-Start Bestsellers

**REQ-070-007**: `BestsellersJob` (nightly, per tenant) computes per-category
sales-volume top-N from `order_items` and writes `recommendation_rankings`
(`rail = bestseller`, `scope_key = category_id`).
`RecommendationServiceInterface::bestsellersForCategory()` reads and
live-filters them. Personalized and related rails fall back to bestsellers in
the relevant category when no stronger signal exists.
- **Acceptance**: A new buyer (no order history) requesting personalized picks
  receives bestsellers from their recently-viewed categories (or tenant
  trending if none), never an error or empty-when-stock-exists response.

### Personalized (Content-Based, Single-Tenant)

**REQ-070-008**: `RecommendationServiceInterface::personalized()` builds a taste
profile from the authenticated user's own **tenant** order history
(`order_items` → `products` → categories/brands), recommends publishable,
not-yet-purchased products in those categories/brands scored by tenant
popularity, and applies REQ-070-001. Cold-start (no orders) falls back to
bestsellers in the user's recently-viewed categories, else tenant trending.
- **Acceptance**: A user who bought only in tenant A never receives a
  tenant-B product; a user with orders only in category X receives products
  predominantly in category X; an excluded (`scope = personalized`) product
  never appears.

### Public Access

**REQ-070-009**: The related, FBT, trending, recently-viewed, and track
endpoints are accessible without authentication; only personalized requires
`auth:user-api`.
- **Acceptance**: An unauthenticated request to related/FBT/trending/
  recently-viewed succeeds; an unauthenticated request to personalized is
  rejected (401).

### Telemetry (Non-Blocking)

**REQ-070-010**: The track endpoints enqueue `recordView()` /
`recordImpression()` work and return `202 Accepted` immediately; the queued
`RecordRecommendationImpressionJob` upserts `recommendation_metrics`. The
serve path performs **no** synchronous metrics write.
- **Acceptance**: A track request returns 202 in ≤ the non-track response
  latency class; `recommendation_metrics` is populated only after the queue
  worker runs; a failed beacon never breaks a browse request.

### Tenant Performance View

**REQ-070-011**: `GET /recommendations/performance` returns aggregated
impressions/clicks per rail (and per product) over `?days=` from
`recommendation_metrics`, scoped to the caller's tenant.
- **Acceptance**: A tenant admin sees only their own tenant's metrics;
  cross-tenant ids return nothing; the response groups by rail and day.

## Compliance Gaps (this spec closes)

| Gap | Source | Severity |
|---|---|---|
| Existing User-guard stub gates everything behind `auth:user-api`, contradicting the doc's "Guest / User \| public" actor row | Scope/doc mismatch | Medium |
| No backed enums exist despite the doc defining exact value sets (relation types, exclusion scopes) | Constitution Principle III | Medium |
| Prior spec's deferral rationale factually invalid (Order is implemented) | Doc-vs-reality drift | High |
| Prior spec cited stub `Review` as a pattern reference | Reference accuracy | Low |

## Success Criteria

- No served recommendation ever includes an unpublished, out-of-stock
  (non-backorder), or vendor-unapproved product, regardless of what a stale
  precomputed row says.
- A tenant's curation choices (pin/exclude) always override computed scores.
- Guest (unauthenticated) users can see related/FBT/trending/recently-viewed
  rails without any login requirement.
- Personalized picks never leak a product or signal from another tenant.
- A tenant with too little data for a given rail gets a sensible fallback
  (cold-start → bestsellers → trending) rather than an error.
- Every rail that the doc lists is served (the deferred set is exactly
  ML / collaborative filtering / embeddings — nothing else).

## Tenant Isolation Rules

- `product_relations`, `recommendation_exclusions`, `recommendation_rankings`,
  and `recommendation_metrics` are all tenant-scoped via `tenant_id`, resolved
  from context, never the request body.
- Recently-viewed Redis keys are namespaced per `(tenant, user|session)` — no
  cross-tenant signal leakage (doc: *"tenant-local behavior only"*).
- FBT, trending, bestseller, and personalized queries are all
  `where('tenant_id', $ctxTenantId)`; personalized additionally scopes to the
  user's own orders within that tenant.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| `ProductRelation` | A precomputed or curated product-to-product relation with a type, score, optional placement | Yes |
| `RecommendationExclusion` | A tenant's opt-out of a product from a specific recommendation scope | Yes |
| `RecommendationRanking` | A tenant-global ordered list (trending, per-category bestsellers) | Yes |
| `RecommendationMetric` | A daily impression/click rollup row for the performance endpoint | Yes |

## Reference Modules

- `Banner` — cleanest CRUD vertical: controller/ACL form-request/resource/
  service-repo/route-file shape and `tenant_acl.php` + `registerConfig()`.
- `Order` — Service/Repository/transaction/enum depth; the exact `order_items`
  schema (`variant_id`, `quantity`, `tenant_id`, nullable soft refs) the FBT/
  trending/bestseller/personalized jobs read; the `try/catch
  BindingResolutionException` optional-contract pattern reused for
  `StockResolverInterface`.
- `Dashboard` / `Settings` — `Cache::remember` pattern and per-key TTL usage.

> `Review` is **not** a reference (stub). See research.md R9.

## Documentation Sources

- `documentation/modules/recommendation-engine.md`
- `documentation/planning/19-customer-retention-search.md`
- `.specify/memory/constitution.md`

## Edge Cases

- A tenant with too few products for meaningful content similarity (brand-new
  catalog): `RelatedProductsJob` produces fewer/zero `similar` rows; the serve
  endpoint returns an empty (not error) response, or falls back to bestsellers
  in the same category when available.
- A curated (pinned) product that later becomes unpublished: still
  re-validated at serve time (REQ-070-001 applies to curated rows too); never
  served regardless of the pin.
- A product deleted from the catalog after a precomputed row was written:
  soft-ref join yields no live row; filtered out (never 500s).
- An `order_items` row whose `product_id`/`variant_id` is null (deleted
  snapshot): skipped by co-occurrence/velocity jobs; never contributes.
- Vendor suspended in this tenant but active globally: two-layer gating (R6)
  drops their products from this tenant's rails only.
- `StockResolverInterface` unbound (Inventory absent): stock leg skipped;
  publishability still enforced — never a hard failure.

## Assumptions

- `Modules/Product` and `Modules/Order` remain implemented and their schemas
  stable (verified 2026-08-06).
- Redis is available (already used elsewhere for caching).
- The optional `StockResolverInterface` binding is only present if
  `Modules/Inventory` ships an implementation in a later task; until then,
  stock eligibility is gracefully skipped (publishability still applies).
- "Trending" uses sales velocity from `order_items` (a real signal now that
  Order is implemented), not a view-count aggregation, which the doc does not
  specify as an MVP path.

## Dependencies

- **Requires (real now)**: `Product`, `Order`, `Vendor` (`tenant_vendors`).
- **Optional**: `Inventory` (via `StockResolverInterface`), `Wishlist`
  (interest signal — future enhancement, not required this pass).
- **Enables**: When the platform later justifies it, ML/collaborative-filtering
  can be added behind the same serving/filtering/curation infrastructure
  without restructuring this spec.

## Out of Scope

- True ML / collaborative-filtering / embeddings — explicitly P3 per the doc's
  own TODO (*"evaluate collaborative filtering ... once order volume justifies it"*).
- Wishlist/cart interest-signal integration beyond what personalized already
  derives from orders (future enhancement).
- A view-count-based trending variant (sales-velocity is the chosen MVP signal).
- Any Admin or Vendor surface (the doc gives neither actor a capability here).
