# Storefront Module — Implementation

> **Status**: Draft
> **Spec Type**: IMPLEMENT
> **Phase**: Discovery, Growth, Storefront (Tier 10, per `specs/SPEC-KIT-BACKLOG.md`)
> **Feature ID**: 073
> **Module**: `Modules/Storefront/`

## Overview

Storefront is the public-facing composition layer every buyer's browsing
session goes through — resolving the tenant, assembling catalog + CMS +
banner + SEO + reviews + recommendations into single, cacheable responses
(home page, product detail, product listing) — plus the storefront-wide
configuration that wraps every storefront (settings, maintenance mode,
announcement bar, branding) and the tenant-provisioning step that gives
each new storefront its default pages and menus.

## Problem / Current State

`Modules/Storefront/` is pure scaffold:

- Five **dead, duplicate** migrations + models — `StorefrontPage` /
  `StorefrontPageTranslation` / `StorefrontMenu` / `StorefrontMenuItem`
  (static-page and navigation-menu CRUD) plus `StorefrontSettings`. Only
  the settings table has a distinct, non-duplicate purpose.
- A stub `User\StorefrontController` returning Blade views from a
  resource controller behind `auth:user-api` — none of which matches the
  documented public-composition surface.
- Empty `admin-api.php`, `tenant-api.php`, `vendor-api.php`; no
  Contracts / Services / Repositories / ACL / Form Requests / Resources.

### Two responsibilities in the doc — both must be delivered

`documentation/modules/storefront.md` describes **two** responsibilities,
and both are in scope:

1. **Storefront-wide configuration & lifecycle** (doc main section,
   lines 12–171): announcement bar, maintenance mode, social links,
   cookie-consent, branding (favicon/logo/OG image), and — critically —
   the **pre-seeding of default pages** (`about`, `terms`, `privacy`,
   `contact`) for new tenants (doc lines 163–171) plus the
   **maintenance-mode gate**.
2. **Public composition / BFF layer** (doc Business Feature Brief, lines
   179–206): the public-in-`user-api` layer that resolves the tenant,
   assembles catalog + CMS + banner + SEO into single, cached responses.

### Duplicate-ownership resolution (CMS owns pages/menus)

CMS (`043-cms`, fully implemented) is the single source of truth for
custom pages and navigation menus: it ships real `CmsPage` /
`CmsPageTranslation` / `NavigationMenu` / `NavigationMenuItem` /
`ContentBlock` models, services, public routes
(`/api/user/v1/cms/pages`, `/api/user/v1/cms/navigation-menus/{location}`,
etc.), and a `StorefrontTenantResolver`. Storefront's own
`StorefrontPage` / `StorefrontMenu` / `StorefrontMenuItem` describe the
**same concept** and are unbuilt, unused scaffold.

Per the locked Clarification (Session 2026-08-07), Storefront's page/menu
tables and models are **dropped** (hard-down migrations provided) —
CMS's real implementation is consumed, not duplicated. Storefront's
default-page *provisioning* responsibility is satisfied by seeding
**`CmsPage` rows** through CMS's own service on tenant creation.

### Two prerequisites the doc's Brief depends on, both absent today

- **No vendor-suspension event exists.** The Brief requires that
  "vendor suspension purges cached pages containing their products
  (event-driven invalidation)." But `Vendor\App\Services\
  TenantVendorService::suspend()` mutates the `tenant_vendors` row and
  dispatches nothing — so event-driven invalidation is unbuildable as-is.
- **No home-page-configuration storage exists.** The Brief requires a
  tenant-admin-configurable home page ("hero banners, featured
  categories/products"), but nothing stores that layout today.

This spec closes both: a `TenantVendorStatusChanged` event is added to
`Modules\Vendor` (additive, non-breaking), and `storefront_settings`
gains a `home_config` JSON column for the configurable home layout.

## Outcome

`Modules/Storefront` ships:

- `StorefrontSettingsServiceInterface` — full CRUD for the one-row-per-
  tenant settings entity, including the new `home_config` (featured
  collections) JSON.
- `StorefrontCompositionServiceInterface` — `home()`, `productDetail()`,
  `productListing()` aggregating already-real `Product`, `Cms`, `Banner`,
  `Seo`, `Review`, and `RecommendationEngine` data into tenant-resolved,
  cached responses.
- `MaintenanceModeMiddleware` — gates unauthenticated storefront routes
  to 503 when `maintenance_mode` is on; Tenant/Admin APIs stay open.
- `TenantVendorStatusChanged` event in `Modules\Vendor` + a Storefront
  listener that flushes the affected tenant's composed-page cache.
- A `ProvisionDefaultPages` listener on `eloquent.created: Tenant` that
  seeds the four default `CmsPage` rows (draft) + a default navigation
  menu through CMS's services.
- Dead `StorefrontPage` / `StorefrontMenu` / `StorefrontMenuItem` tables,
  models, and filters removed (CMS is canonical).

`vendor-api.php` stays empty — Vendor Admin has no storefront capability
in this MVP (doc: "vendor pages Phase 2").

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Guest / Customer | public / `user-api` | Browse everything published — home, PDP, PLP, public settings | One resolved tenant |
| Tenant Admin | `tenant-api` | Configure storefront settings (incl. home layout) and maintenance mode | Own tenant |
| Platform Admin | `admin-api` | Cross-tenant read oversight of settings | All tenants |

Vendor Admin has no capability in this MVP (correctly deferred to Phase 2
in both doc sections).

## User Stories

- **US1** As a **Tenant Admin**, I want to configure my storefront's
  announcement bar, branding, social links, and home-page layout so that
  merchandising is self-service and deploys are not required.
- **US2** As a **Tenant Admin**, I want maintenance mode to hide my
  storefront from buyers while keeping my own admin access, so I can
  perform upkeep safely.
- **US3** As a **buyer**, I want a single home-page response composing
  banners, featured collections, and CMS content so the page renders in
  one round trip.
- **US4** As a **buyer**, I want a product detail page composing
  variants, prices, stock status, review summary, related items, and SEO
  metadata in one response, so the page renders in a single round trip.
- **US5** As a **buyer**, I want a filterable product listing that
  behaves identically to the catalog's own filtering, so search/browse
  is consistent.
- **US6** As a **buyer**, I want a suspended vendor's products to
  disappear from cached pages promptly, so I'm never shown something I
  can't actually buy.
- **US7** As a **new tenant**, I want my storefront to come with default
  About / Terms / Privacy / Contact pages and a main menu, so I can open
  for business without first creating compliance content by hand.

## Functional Requirements

### Storefront Settings

**REQ-073-001** — `StorefrontSettingsServiceInterface::get(int $tenantId): StorefrontSettings`
upserts a default row on first access (one row per tenant, matching the
`unique(tenant_id)` constraint); `update(array $data, int $tenantId): StorefrontSettings`
persists announcement bar, maintenance mode/message, cookie consent,
footer copyright, social links, custom CSS, favicon/logo/OG image, and
the new `home_config` JSON.
- **Acceptance**: Each tenant has exactly one settings row; updating one
  tenant's settings never affects another's; `tenant_id` is always
  resolved from context, never the request body.

### Home-Page Configuration

**REQ-073-002** — The `home_config` JSON (on `storefront_settings`)
stores the tenant admin's chosen home layout: an ordered list of
sections (e.g. `featured_category`, `featured_products`,
`banner_placement`) each with the references needed to compose them.
`StorefrontCompositionServiceInterface::home(int $tenantId, string $locale, int $currencyId): array`
reads `home_config` and resolves each section to real, published,
approved-vendor content; a tenant with no `home_config` gets a sensible
default composition.
- **Acceptance**: Only published/active/approved-vendor content is ever
  serialized; `tenant_id` never appears in the payload; a tenant with
  zero configured sections still gets a valid (possibly empty-sections)
  response, never an error.

### Maintenance Mode

**REQ-073-003** — `MaintenanceModeMiddleware` returns 503 with the
tenant's `maintenance_message` (sensible default if unset) for
unauthenticated storefront routes when
`storefront_settings.maintenance_mode = true`. The Tenant Admin's own
API and the Platform Admin API remain accessible regardless.
- **Acceptance**: A guest hitting any public storefront route during
  maintenance gets 503 with the configured message; the Tenant Admin who
  enabled it can still manage their storefront via `tenant-api`; the
  middleware never reads `tenant_id` from the body.

### Product Detail Composition

**REQ-073-004** — `StorefrontCompositionServiceInterface::productDetail(string $slug, int $tenantId, string $locale, int $currencyId): array`
composes the product (variants, attributes, images), a stock-status
derived badge (`InventoryServiceInterface::getBalance()` per variant,
fail-open when no balance row), `Review`'s rating summary,
`RecommendationEngine`'s related products (`forProduct()`),
`Seo`'s meta (`getMeta(PRODUCT)`) + JSON-LD (`forProductJsonLd()`), and
banner placements for `product_page_side`.
- **Acceptance**: A product page for an unpublished, non-published, or
  suspended-vendor product returns not-found, not a partial payload;
  every sub-section degrades gracefully to an empty/default state
  (e.g. zero reviews → empty rating summary, not a missing key);
  `tenant_id` never appears in the response.

### Product Listing Composition

**REQ-073-005** — `StorefrontCompositionServiceInterface::productListing(array $filters, int $tenantId, string $locale, int $currencyId, int $perPage = 12): array`
composes a paginated, filterable listing by delegating to
`ProductServiceInterface::getAll()` with `tenantId` and `published => true`
forced in (reusing `ProductFilter`, not a divergent reimplementation),
and adds `Seo` meta for the category/entity when applicable.
- **Acceptance**: Listing filters (`search`, `categoryId`, `brandId`,
  `minPrice`, `maxPrice`, `sort`, etc.) behave identically to the
  Product module's own filtering for the same criteria; only published
  content appears; `tenant_id` never appears in the payload.

### Cache Strategy with Event-Driven Invalidation

**REQ-073-006** — Composed responses are cached per
`(tenant, locale, currency, page-specific key)`. A
`TenantVendorStatusChanged` event (newly added to `Modules\Vendor`,
dispatched on every `tenant_vendors` status transition —
approve/suspend/reject/reset-to-pending) triggers a Storefront listener
that flushes **all** of the affected tenant's composed-page cache entries
(home + all PDPs + all PLPs for that tenant), so a vendor suspended
mid-session has their products excluded on the next request, not served
stale until natural expiry.
- **Acceptance**: A vendor suspended after a page was cached is excluded
  on the next request to that tenant's composed pages; the cache flush
  is scoped to the one affected tenant (flushing tenant A's cache never
  touches tenant B's); the event is additive to `Modules\Vendor` and
  changes no existing Vendor behavior.

### Default-Page Provisioning

**REQ-073-007** — A `ProvisionDefaultPages` listener on
`eloquent.created: Modules\Tenant\App\Models\Tenant` seeds four default
draft `CmsPage` rows (`about`, `terms`, `privacy`, `contact`) and one
default `NavigationMenu` (`main-menu`) for the new tenant through CMS's
own services, mirroring the `Settings` module's
`ProvisionTenantSettings` pattern (synchronous, swallow-and-log on
failure). The tenant admin fills in content later; pages start as
`draft` so nothing goes live by accident (REQ-043-001 invariant
preserved).
- **Acceptance**: Creating a tenant produces exactly the four default
  pages (one per slug, tenant-scoped) and the default menu, owned by
  that tenant; a provisioning failure logs and does not roll back tenant
  creation; re-running provisioning (idempotency) does not duplicate
  rows; cross-tenant isolation holds — tenant A's provisioning never
  creates rows owned by tenant B.

## Compliance Gaps

| Gap | Source | Severity | Resolution |
|---|---|---|---|
| Doc main section describes `StorefrontPage`/`StorefrontMenu` CRUD duplicating CMS's (043) real implementation | Documentation drift (duplicate-ownership) | **Resolved** — dead tables/models dropped; CMS consumed |
| Doc "Route files" header omits `user-api.php`, contradicting its own "API Endpoints" + Brief | Documentation drift | **Resolved** — `user-api.php` and public routes in scope |
| Brief requires event-driven cache invalidation, but no suspension event exists in `Vendor` | Missing prerequisite | **Resolved** — `TenantVendorStatusChanged` event added to `Vendor` (additive) |
| Brief requires tenant-admin-configurable home page, but no layout storage exists | Missing prerequisite | **Resolved** — `home_config` JSON added to `storefront_settings` |
| Doc requires default-page pre-seeding (lines 163–171); prior spec omitted it | Spec gap vs doc | **Resolved** — `ProvisionDefaultPages` listener seeds `CmsPage`s |
| `StorefrontSettings` model uses `is_active`-less `HasActiveScope` on pages; pages have no maintenance | Pre-existing scaffold bug | **Resolved** — page model deleted entirely |

## Success Criteria

- A single home / PDP / PLP request returns the fully composed payload
  in one round trip; no composed response ever leaks `tenant_id`.
- Only published / active / approved-vendor content appears in any
  composed response.
- Maintenance mode hides the storefront from guests while preserving
  Tenant/Admin access.
- A vendor suspension is reflected in cached composed pages on the next
  request, not after natural cache expiry, and only for the affected
  tenant.
- Creating a new tenant yields the four default draft pages + the
  default menu with no manual steps; provisioning failure never rolls
  back tenant creation.
- A tenant admin can configure their home layout and branding without a
  deploy.

## Tenant Isolation Rules

- `storefront_settings` (incl. `home_config`) is tenant-scoped via
  `tenant_id` (unique per tenant), always resolved from resolved context
  (auth claim → host subdomain → validated `X-Tenant-ID` header), never
  the request body.
- Every composed response is scoped to the one resolved tenant — no
  cross-tenant data ever appears in a single response.
- The cache-flush listener scopes its purge to the one affected tenant.
- The default-page provisioning listener reads `tenant_id` from the
  created `Tenant` model event payload, never the request.
- A wrong-tenant or unresolvable-tenant request returns **404**, never
  403 (anti-enumeration), matching the platform-wide invariant.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| `StorefrontSettings` | A tenant's storefront-wide configuration (announcement bar, maintenance mode, branding, `home_config`) | Yes (one row per tenant) |
| `TenantVendorStatusChanged` (event) | Fired by `Vendor` on `tenant_vendors` status transitions; carries `tenantId`, `vendorId`, `status` | Yes (carries tenant) |

`StorefrontPage` / `StorefrontPageTranslation` / `StorefrontMenu` /
`StorefrontMenuItem` are **removed** by this spec — CMS's real
`CmsPage` / `NavigationMenu` are the single source of truth.

## Reference Modules

- `Cms` (`043-cms`) — the real pages/menus/content-blocks this module
  composes and seeds into (not duplicates).
- `Settings` (`032-settings`) — the canonical pattern for: ServiceProvider
  config merging, interface binding, lazy per-action tenant resolution,
  and the synchronous `ProvisionTenantSettings` listener this module's
  `ProvisionDefaultPages` mirrors.
- `Product` (`035-product-audit`) — its `resolvedTenantId()` (auth claim
  → validated `X-Tenant-ID` → 404) and `published()` scope are the
  composition layer's tenant-resolution and publish-gate precedent.
- `Vendor` (`030-vendor-audit`) — owns `TenantVendorService`, where the
  new status-changed event is dispatched.
- `Banner` (`038-banner-audit`) / `Review` (`071-review`) / `Seo`
  (`072-seo`) / `RecommendationEngine` (`070`) — real data sources the
  composition endpoints aggregate via their service contracts.

## Documentation Sources

- `documentation/modules/storefront.md` (both the main section and the
  Business Feature Brief).
- `documentation/planning/17-seo-storefront-cms.md` (Part B).
- `.specify/memory/constitution.md` (Principles I, II, IV especially).
- `Modules/Cms/App/{Contracts,Services,Support/StorefrontTenantResolver}`
  and `specs/043-cms/` (canonical pages/menus/content-blocks).
- `Modules/Settings/App/Listeners/ProvisionTenantSettings.php` and its
  `EventServiceProvider` registration (the provisioning pattern).
- `Modules/Product/App/Http/Controllers/User/ProductController.php`
  (`resolvedTenantId()` precedent).
- `Modules/Vendor/App/Services/TenantVendorService.php` (where the new
  event is dispatched).

## Edge Cases

- A product with no reviews → composed PDP includes an empty rating
  summary (`avg_rating: 0`, `review_count: 0`), not a missing key.
- A variant with no inventory balance row → stock badge is
  fail-open/"unknown" (per Cart's existing Inventory contract usage),
  never a 500.
- A tenant with `maintenance_mode` on but no `maintenance_message` → a
  sensible default message is returned, never a blank 503 body.
- A home composition for a tenant with zero active banners or zero
  configured sections → returns empty arrays, not an error.
- A `TenantVendorStatusChanged` event arrives for a tenant with no
  storefront cache yet → the listener no-ops cleanly.
- `ProvisionDefaultPages` runs for a tenant that somehow already has one
  of the default slugs → existing rows are left untouched (idempotent).
- Cache store does not support tagging (e.g. array/file in tests) → a
  tenant-prefix key sweep is used instead of tag-based flushing.

## Assumptions

- The four default pages are seeded as `draft` and left for the tenant
  admin to publish; this spec does not auto-publish them (preserves
  REQ-043-001's "never live by accident" invariant). The Contact page
  references the existing `ContactMessage` surface by URL only — no new
  contact form is built here.
- `home_config` is a tenant-admin-edited JSON document with a documented
  shape; this spec ships a small, well-defined initial schema
  (ordered sections with `type` + references) rather than a full visual
  page builder.
- Vendor microstore pages (doc's listed open decision, "Phase 2 or 3")
  are out of scope.
- SSR/edge caching (doc's open decision) is out of scope — this spec
  builds application-level caching per tenant/locale/currency;
  infrastructure-level edge caching is a separate, later decision.

## Dependencies

- **Requires (all already real)**: `Product` (035), `Cms` (043),
  `Banner` (038), `Seo` (072), `Review` (071),
  `RecommendationEngine` (070), `Inventory`, `Vendor` (030),
  `Tenant`, `Core`, `BaseModule`.
- **Modifies**: `Modules\Vendor` (additively — one new event class +
  dispatch call, no behavior change); `Modules\Storefront` (rebuilt).
- **Enables**: a headless frontend can render home / PDP / PLP from
  single composed responses instead of orchestrating many API calls;
  every new tenant opens with compliant default content.

## Out of Scope

- Building `StorefrontPage` / `StorefrontMenu` / `StorefrontMenuItem`
  CRUD (CMS already owns this — the dead Storefront versions are
  *dropped*, not built).
- Vendor microstore pages (Phase 2/3 per the doc).
- A visual page-builder UI for `home_config` (this spec defines a JSON
  schema + the composition that reads it; an editor UI is front-end
  work).
- SSR / edge / CDN caching strategy.
- Replacing CMS's public page/menu routes — they remain canonical and
  are consumed, not moved.

## Clarifications

### Session 2026-08-07 (replan)

- **Q1**: CMS (043) already has real, functionally-identical page/menu
  tables and a working service. Should this spec (A) build Storefront's
  own separate page/menu CRUD as literally described in the doc's main
  section, or (B) treat that as a duplicate-ownership documentation
  issue — consume CMS's real implementation and drop Storefront's dead
  page/menu tables/models?
  → **A: (B) Consume CMS; drop the dead Storefront page/menu tables and
  models.** A second parallel page/menu CRUD for the same concept is the
  exact dual-implementation drift the rollout has been resolving.
  Default-page provisioning is satisfied by seeding `CmsPage` rows
  through CMS's services.

- **Q2**: The Brief requires event-driven cache invalidation on vendor
  suspension, but `Vendor\App\Services\TenantVendorService::suspend()`
  dispatches no event. Implement via (A) additively adding a
  `TenantVendorStatusChanged` event to Vendor + a Storefront listener,
  or (B) short-TTL cache only with no Vendor change?
  → **A: (A) Add the event to Vendor + listener in Storefront.** (A)
  fully satisfies the Brief's "event-driven" requirement and is a small,
  additive, non-breaking cross-module change. (B) only loosely meets the
  requirement and leaves stale content within the TTL window.
