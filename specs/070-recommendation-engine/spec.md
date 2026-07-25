# RecommendationEngine Module — Implementation

> **Status**: Draft
> **Spec Type**: IMPLEMENT
> **Phase**: Discovery, Growth, Storefront (Tier 10, per `specs/SPEC-KIT-BACKLOG.md`)
> **Feature ID**: 070
> **Module**: `Modules/RecommendationEngine/`

## Overview

RecommendationEngine provides product recommendation rails — related
products, frequently bought together, personalized picks, recently viewed,
and tenant-curated placements — starting rules-based and cacheable before
any ML pipeline.

## Problem / Current State

`Modules/RecommendationEngine/` is a 100% scaffold: zero migrations, zero
Contracts/Services/Repositories. `admin-api.php`/`vendor-api.php` are
correctly empty — the doc's own "Guards" header lists only `public`/
`user-api`/`tenant-api`, and the Actors table explicitly gives Vendor Admin
"None" capability (a fairness rule against pay-for-placement).

**Notable first in this rollout: the doc explicitly says not to build this
yet.** The Business Feature Brief states: "**Deferred — P3.** Documented
for planning completeness; not scheduled before Phase 14." Unlike other
scaffolded modules in this rollout (simply undated), this one's own
documentation is explicit that it isn't meant to be built now. This spec
still follows the rollout's own mandate to produce a spec for every module,
but scopes deliberately small, matching the doc's own explicit intent.

**Existing stub gates everything behind auth incorrectly.** The current
User-guard route wires everything through `auth:user-api` middleware, but
the doc's own Actors table explicitly lists "Guest / User | `public`" —
recommendation rails on product/cart pages should be visible without
login; only the personalized-picks endpoint genuinely requires
authentication.

**Dependency reality.** Of the doc's five recommendation types, three are
genuinely buildable today: **related products** (category/attribute
content similarity, needs only `Product`, already real), **recently
viewed** (Redis + a product-view hook, `Product` already real), and
**tenant curation** (pin/exclude, needs only this module's own new tables).
**Frequently bought together** needs confirmed `order_items` co-occurrence
data, and **personalized/collaborative-filtering** needs real order
volume per the doc's own TODO ("evaluate collaborative filtering... once
order volume justifies it") — `Order` (050) is specced but not implemented
in this rollout, so neither has real data to compute from yet.

## Outcome

`Modules/RecommendationEngine` gains `ProductRelation`/
`RecommendationExclusion` models with a full Contract/Service/Repository
stack; a nightly `RelatedProductsJob` computing content-similarity scores;
Redis-backed recently-viewed with a 30-day TTL; tenant curation
(pin/exclude per placement); and serve-time re-validation against live
product/vendor-approval status (never trusting a stale precomputed
snapshot alone) — across public/User/Tenant surfaces. Frequently-bought-
together and personalized-picks endpoints exist and are registered but
return the same explicit "not yet available" shape this rollout already
established for Dashboard (063)/Reports (064)/Webhook (069), since neither
has real data to compute from yet.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Guest/Customer | public / `user-api` | See related/recently-viewed rails; personalized picks require auth | Own tenant, published items only |
| Tenant Admin | `tenant-api` | Pin/exclude products per placement, view performance | Own tenant |

Vendor Admin has no capability at all — confirmed correct per the doc's
own Actors table (organic placement only, fairness rule).

## User Stories

- As a **Guest**, I want to see related products on a product page without logging in, so that discovery doesn't require an account.
- As a **Customer**, I want my recently-viewed list to persist across a session without cluttering my account data permanently, so that it's useful but not a privacy liability.
- As a **Tenant Admin**, I want to pin or exclude specific products from a rail, so that I control merchandising even before any ML-driven personalization exists.
- As a **Customer**, I want a recommendation to never show me an out-of-stock or unpublished item, even if it was in-stock when the nightly job last ran.

## Functional Requirements

### Related Products (Content Similarity)

**REQ-070-001**: `RelatedProductsJob` (nightly, per tenant) computes category/attribute-similarity scores between products and writes top-N `ProductRelation` rows (`type = similar`); `RecommendationServiceInterface::forProduct(int $productId): Collection` reads these rows, re-validates each candidate against the product's *live* status (published, in-stock or backorder-enabled, vendor approved) at serve time, and applies any `RecommendationExclusion` for the tenant.
- Acceptance: A product that was in-stock when the nightly job ran but has since sold out never appears in a served response, even though its precomputed row still exists.

### Recently Viewed

**REQ-070-002**: A product-detail view pushes the product id onto a capped, deduped Redis list keyed `tenant:{id}:user:{id}:recently_viewed` with a 30-day TTL; `RecommendationServiceInterface::recentlyViewed(int $tenantId, int $userId): Collection` reads this list, filtered the same way as REQ-070-001.
- Acceptance: Viewing the same product twice doesn't duplicate it in the list; the list never exceeds its configured cap; an entry disappears after 30 days of inactivity.

### Tenant Curation

**REQ-070-003**: A Tenant Admin can pin (`type = curated` `ProductRelation`) or exclude (`RecommendationExclusion`, scoped `all`/`similar`/`fbt`) specific products per placement (product page, cart page, homepage); an excluded product never appears in any rail for that scope, regardless of its computed score.
- Acceptance: Excluding a product from `similar` removes it from related-products rails but not necessarily from a future frequently-bought-together rail if scoped only to `similar`.

### Not-Yet-Available Recommendation Types

**REQ-070-004**: `RecommendationServiceInterface::frequentlyBoughtTogether()` and `::personalized()` are registered endpoints that always return the doc's own explicit "not yet available" shape, since their required data source (`Order`) has no real, populated data in this rollout yet.
- Acceptance: Calling either endpoint never queries a nonexistent/empty `order_items` table for a misleading result — it always returns the same stable unavailable response.

### Public Access

**REQ-070-005**: The related-products and recently-viewed endpoints are accessible without authentication (`public` guard, per the doc's own Actors table); only the personalized-picks endpoint requires `auth:user-api`.
- Acceptance: An unauthenticated request to the related-products endpoint succeeds; an unauthenticated request to the personalized-picks endpoint is rejected (401).

## Compliance Gaps

| Gap | Source | Severity |
|---|---|---|
| Existing User-guard stub gates everything behind `auth:user-api`, contradicting the doc's own explicit "Guest / User \| public" actor row | Scope/doc mismatch | Medium |
| No `ProductRelationType`/`RecommendationExclusionScope` backed enums exist despite the doc defining exact value sets | Constitution Principle III | Medium |

## Success Criteria

- No served recommendation ever includes an unpublished, out-of-stock (non-backorder), or vendor-unapproved product, regardless of what a stale precomputed row says.
- A tenant's curation choices (pin/exclude) are always respected, overriding computed scores.
- A recommendation type with no real data source never returns a misleading result — always the same explicit unavailable shape.
- Guest (unauthenticated) users can see related-products and recently-viewed rails without any login requirement.

## Tenant Isolation Rules

- `product_relations`/`recommendation_exclusions` are tenant-scoped via
  `tenant_id`, always resolved from context, never the request body.
- Recently-viewed Redis keys are namespaced per `(tenant, user)` — no
  cross-tenant signal leakage, per the doc's own explicit rule.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| `ProductRelation` | A precomputed or curated product-to-product relation with a type and score | Yes |
| `RecommendationExclusion` | A tenant's opt-out of a product from a specific recommendation scope | Yes |

## Reference Modules

- `Dashboard` (`063-dashboard`) / `Reports` (`064-reports`) / `Webhook` (`069-webhook`) — the "build the generic infrastructure, real data only for currently-real producers, explicit unavailable shape for the rest" resolution this spec applies to frequently-bought-together and personalized picks.

## Documentation Sources

- `documentation/modules/recommendation-engine.md`
- `.specify/memory/constitution.md`

## Edge Cases

- A tenant with too few products for meaningful content-similarity scoring
  (e.g. a brand-new catalog) — `RelatedProductsJob` simply produces fewer
  or zero `ProductRelation` rows for that tenant; the serve-time endpoint
  returns an empty (not error) response.
- A curated (`pinned`) product that later becomes unpublished — still
  re-validated against live status at serve time (REQ-070-001's
  re-validation applies to curated rows too, not just computed ones); an
  unpublished pinned product is never served regardless of the tenant's
  pin.

## Assumptions

- Per the doc's own explicit "Deferred — P3" framing, this spec builds only
  the three genuinely-real-data-backed capabilities (related products,
  recently viewed, curation); frequently-bought-together, personalized
  picks, trending products, and cold-start-to-category-bestsellers are all
  deferred together, since all of them ultimately need real order-volume
  data this rollout doesn't have yet.
- "Trending products" (mentioned in the doc's Responsibility line but not
  detailed in any specific workflow) is treated as part of the deferred
  set — no real trending signal exists without either Order data or a
  view-count aggregation this spec doesn't build.

## Dependencies

- **Requires**: `Product` (already real).
- **Enables**: Once `Order` (050) is implemented, `FrequentlyBoughtTogetherJob` and personalized/collaborative-filtering can be added as new real capabilities without restructuring this spec's serving/filtering/curation infrastructure.

## Out of Scope

- Frequently bought together — needs real `order_items` co-occurrence data, not available yet.
- Personalized/collaborative-filtering recommendations — needs real order volume, not available yet, and explicitly P3 per the doc's own TODO.
- Trending products — no real sales-volume or view-count aggregation signal built in this pass.
- Cold-start fallback to category bestsellers — depends on sales-volume data, deferred alongside frequently-bought-together.
- ML-based recommendation pipelines — explicitly out of scope per the doc's own "rules-based... before introducing ML pipelines" framing.

## Clarifications

_(none — the doc's own explicit "Deferred — P3" framing and dependency
reality together resolve scope without requiring a `/speckit.clarify`
question)_
