# Research: RecommendationEngine Module Implementation

## R1 — Respecting the doc's own "Deferred — P3" framing

**Decision**: Build only related products, recently viewed, and tenant
curation; everything else stays explicitly unavailable.

**Evidence**: The doc's own Business Feature Brief: "**Deferred — P3.**
Documented for planning completeness; not scheduled before Phase 14."

**Rationale**: This is the first module in the rollout whose own
documentation explicitly states it isn't meant to be built yet. Combined
with the genuine data-availability gap (frequently-bought-together and
personalized picks need real order data that doesn't exist), the correct
scope is the smallest subset that's both real-data-backed and directly
useful today (catalog-based discovery), leaving the genuinely deferred
capabilities deferred rather than forcing them with fabricated data.

## R2 — Fixing the public-access gap

**Decision**: Related-products and recently-viewed endpoints require no
authentication; only personalized-picks does.

**Evidence**: Doc's own Actors table: "Guest / User | `public` | Sees rails
on product/cart pages." The existing stub route wraps everything in
`auth:user-api` middleware.

**Rationale**: A storefront product page is browsed by guests far more
often than logged-in users; gating "related products" behind login would
break the module's most basic use case for the majority of traffic.

## R3 — Serve-time re-validation, never trust the snapshot alone

**Decision**: Every served recommendation (whether from a nightly-computed
row or a tenant-curated pin) is re-checked against the product's live
published/stock/vendor-approval status before being returned.

**Evidence**: Doc's own rule: "Precomputed relation rows are re-validated
against live product status at serve time (a nightly job's snapshot can go
stale within the day)."

**Rationale**: A nightly batch computation is, by definition, up to 24
hours stale. Serving a recommendation for a product that sold out or was
unpublished hours after the job ran would be a poor (and potentially
policy-violating, for suspended vendors) user experience. Re-validation is
directly specified by the doc as a requirement, not an optional hardening.

## R4 — Recently viewed stays in Redis, not a new table

**Decision**: No new DB table for recently-viewed; use Redis exactly as
the doc specifies (`tenant:{id}:user:{id}:recently_viewed`, capped, 30-day
TTL).

**Rationale**: The doc explicitly designs this as ephemeral, high-write,
low-durability-requirement data — a poor fit for a relational table and
explicitly documented as a Redis list, not a `Key Entities` DB row. No
reason to deviate from the doc's own correct design choice here.

## R5 — Trending products and cold-start deferred alongside FBT

**Decision**: Trending products and the cold-start-to-bestsellers fallback
are deferred together with frequently-bought-together and personalized
picks.

**Rationale**: Both ultimately need either real order/sales-volume data
(trending, bestsellers) that doesn't exist yet, or a view-count aggregation
this pass doesn't build (trending via views alone would be a different,
smaller feature the doc doesn't actually specify as an MVP path) — treating
them as part of the same deferred set keeps the resolution consistent
rather than inventing a partial substitute the doc never asked for.
