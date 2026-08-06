# Research: Storefront Module Implementation

## R1 — Confirming the CMS duplicate-schema conflict

**Decision**: Do not build `StorefrontPage`/`StorefrontMenu`/
`StorefrontMenuItem` CRUD; the composition layer reads pages/menus through
CMS's own real service.

**Evidence**: `Modules/Cms/App/Models/{CmsPage,CmsPageTranslation,
NavigationMenu,NavigationMenuItem}.php` and their migrations
(`create_cms_pages_table`, `create_navigation_menus_table`, etc.) are real,
already-implemented (043-cms, Tier 4). `Modules/Storefront/App/Models/
{StorefrontPage,StorefrontMenu,StorefrontMenuItem}.php` describe the
functionally identical concept — static pages with translations, and
handle-based navigation menus with items.

**Rationale**: This is the second occurrence in this rollout of two
modules independently building schema for the same real-world concept
(the first was earlier import-job documentation's overlapping import-job
tables, 066/067). The resolution principle is the same: identify which
module's implementation is real and treat it as authoritative, rather than
building a second, competing implementation. Here, CMS's is real and
already shipped; Storefront's is pure scaffold. Building
StorefrontPage/Menu CRUD now would create exactly the kind of drift risk
(two sources of truth for "what are this tenant's pages/menus") this
rollout has already flagged as a problem to avoid.

**Alternatives considered**: Build Storefront's own page/menu CRUD as
literally described in the doc's main section, migrating away from CMS's
implementation later — rejected; this would require deprecating a real,
working module's feature to replace it with a duplicate, a worse outcome
than simply not building the duplicate in the first place.

## R2 — Route-files header treated as stale

**Decision**: `user-api.php` and public routes are in scope, despite the
main section's terse "Route files: `admin-api.php`, `tenant-api.php`" line.

**Rationale**: The same doc's own "API Endpoints" section documents
`/api/user/pages/{slug}`, `/api/user/menus/{handle}`, `/api/user/
storefront/settings` — routes that can only exist on `user-api.php`. The
Business Feature Brief's entire premise is "the public-in-user-api
composition layer." Three separate parts of the same doc (API Endpoints,
Brief's Problem/Outcome, Brief's Actors table) all assume a user-api/public
surface exists; only the one-line "Route files" header omits it — the
header itself is the stale outlier, not the rest of the document.

## R3 — Composition aggregates real dependencies only

**Decision**: `home()`/`productDetail()`/`productListing()` compose from
`Product`, `Cms` (043), `Banner` (038), `Seo` (072), `Review` (071), and
`RecommendationEngine`'s (070) real related-products capability — all
already real in this rollout.

**Rationale**: Unlike most other Tier 9/10 modules, every one of
Storefront's documented dependencies is already real code by this point in
the rollout — no "explicit unavailable" degradation pattern is needed here.
This is a rare case where the full documented MVP is buildable as
specified.

## R4 — Cache invalidation on vendor suspension

**Decision**: A vendor-suspension domain event (already fired by `Vendor`/
the existing tenant-setting integration, both real) triggers invalidation of every cached
composed page containing that vendor's products.

**Evidence**: Doc's own "Marketplace scenarios" note: "vendor suspension
purges cached pages containing their products (event-driven invalidation)."

**Rationale**: A cache keyed only by `(tenant, locale, currency, page key)`
with no invalidation hook would serve stale, suspended-vendor content
until natural expiry — directly contradicting the doc's own stated
requirement and the constitution's general expectation that suspended
content doesn't linger in a customer-visible surface.
