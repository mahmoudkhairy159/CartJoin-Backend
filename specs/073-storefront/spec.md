# Storefront Module — Implementation

> **Status**: Draft
> **Spec Type**: IMPLEMENT
> **Phase**: Discovery, Growth, Storefront (Tier 10, per `specs/SPEC-KIT-BACKLOG.md`)
> **Feature ID**: 073
> **Module**: `Modules/Storefront/`

## Overview

Storefront is the public-facing composition layer every buyer's browsing
session goes through — resolving the tenant, assembling catalog + CMS +
banner + SEO data into single, cacheable responses (home page, product
detail, product listing), plus storefront-wide settings (announcement bar,
maintenance mode, social links, custom branding).

## Problem / Current State

`Modules/Storefront/` has real `StorefrontPage`/`StorefrontPageTranslation`/
`StorefrontMenu`/`StorefrontMenuItem`/`StorefrontSettings` models with all 5
migrations, plus filters — but zero Contracts/Services/Repositories/ACL.

**Severe duplicate-schema conflict found and resolved.** The doc's main
section describes `StorefrontPage`/`StorefrontMenu` as static-page and
navigation-menu CRUD — but `Modules\Cms` (043, already implemented in Tier
4 this rollout) already has its own real, functionally-identical
`CmsPage`/`CmsPageTranslation`/`NavigationMenu`/`NavigationMenuItem` tables
and a full working Contract/Service/Controller stack for the *exact same
concept* (static pages + navigation menus), confirmed via directly reading
CMS's real model and migration files. Meanwhile, Storefront's own separate
Business Feature Brief describes a genuinely distinct responsibility that
doesn't overlap with CMS at all: "the public-in-user-api composition layer
that resolves the tenant... assembles catalog + CMS + banner + SEO data" —
a BFF/aggregation layer combining already-real `Product`, `Cms` (043),
`Banner` (038), `Seo` (072, this session), and `Review` (071, this
session) into single composed responses.

This spec resolves toward: **do not** build
`StorefrontPage`/`StorefrontMenu`/`StorefrontMenuItem` CRUD — dead,
duplicate schema; the composition layer reads pages/menus through CMS's
own already-real service instead. **Do** build `StorefrontSettings` fully
(genuinely unique — no CMS equivalent exists), and **do** build the full
composition/BFF layer per the Brief — every one of its dependencies is
already real in this rollout, unlike most other Tier 9/10 modules, so no
dependency-reality deferral is needed here.

**Route-files header treated as stale, not authoritative.** The main
section's terse "Route files: `admin-api.php`, `tenant-api.php`" line
contradicts its own "API Endpoints" section (which documents
`/api/user/pages`, `/api/user/menus`, `/api/user/storefront/settings`) and
the Brief's entire premise (a public/`user-api` composition layer). This
spec treats the omission as a stale documentation error — `user-api.php`
and public routes are very much in scope.

Vendor Admin is consistently "None directly (vendor pages Phase 2)" across
both sections — correctly deferred; `vendor-api.php` stays empty.

## Outcome

`Modules/Storefront` gains `StorefrontSettingsServiceInterface` (full CRUD
for the genuinely-unique settings entity) and a
`StorefrontCompositionServiceInterface` aggregating already-real modules
into home/PDP/PLP payloads — tenant-resolved, cached per
`(tenant, locale, currency)`, invalidated on vendor suspension — across
Admin/Tenant/public surfaces. `MaintenanceModeMiddleware` gates
unauthenticated storefront routes when `storefront_settings.maintenance_mode`
is on.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Guest/Customer | public / `user-api` | Browse everything published — home, PDP, PLP | One resolved tenant |
| Tenant Admin | `tenant-api` | Configure home layout, featured collections, storefront settings | Own tenant |
| Platform Admin | `admin-api` | Cross-tenant oversight | All tenants |

Vendor Admin has no capability at all in this MVP — confirmed correct per
both doc sections ("vendor pages Phase 2").

## User Stories

- As a **buyer**, I want a product detail page composing variants, prices, stock badges, review summary, and related items in one response, so that the page renders in a single round trip.
- As a **Tenant Admin**, I want to configure my home page's featured collections without a deploy, so that merchandising is self-service.
- As a **Tenant Admin**, I want maintenance mode to hide my storefront from buyers while keeping my own admin access, so that I can perform upkeep safely.
- As a **buyer**, I want a suspended vendor's products to disappear from cached pages promptly, so that I'm never shown something I can't actually buy.

## Functional Requirements

### Storefront Settings

**REQ-073-001**: `StorefrontSettingsServiceInterface::get(int $tenantId): StorefrontSettings` / `update(array $data, int $tenantId): StorefrontSettings` manages the one-row-per-tenant settings entity (announcement bar, maintenance mode, social links, custom CSS, favicon/logo).
- Acceptance: Each tenant has exactly one settings row (upserted on first access, matching the schema's own `unique(tenant_id)` constraint); updating one tenant's settings never affects another's.

### Maintenance Mode

**REQ-073-002**: `MaintenanceModeMiddleware` returns 503 for unauthenticated storefront routes when `storefront_settings.maintenance_mode = true`; Tenant Admin's own API and Platform Admin remain accessible regardless.
- Acceptance: A guest hitting any public storefront route during maintenance gets 503 with the configured `maintenance_message`; the Tenant Admin who enabled it can still manage their own storefront via the Tenant API.

### Home Page Composition

**REQ-073-003**: `StorefrontCompositionServiceInterface::home(int $tenantId, string $locale, int $currencyId): array` assembles active `Banner` placements, featured `Product`/category collections, and any tenant-configured layout into one cached response.
- Acceptance: The response never includes an unpublished, out-of-stock (non-backorder), or suspended-vendor product; `tenant_id` never appears anywhere in the payload.

### Product Detail Composition

**REQ-073-004**: `StorefrontCompositionServiceInterface::productDetail(string $slug, int $tenantId, string $locale, int $currencyId): array` composes the product's variants/prices/stock badges (`Inventory`, real), rating summary (`Review`, 071), related items (`RecommendationEngine`, 070 — using its real, currently-supported related-products capability), and SEO metadata (`Seo`, 072) into one response.
- Acceptance: A product page for a suspended vendor's product returns a not-found response, not a partially-composed payload; every sub-section (reviews, related items, SEO) degrades to an empty/default state gracefully if that piece has no data, never breaking the whole response.

### Product Listing Composition

**REQ-073-005**: `StorefrontCompositionServiceInterface::productListing(array $filters, int $tenantId, string $locale, int $currencyId): array` composes a paginated, filterable product listing reusing `Product`'s existing filter/search capability (`ProductFilter`, already real).
- Acceptance: Listing filters (category, price range, etc.) behave identically to `Product`'s own existing filtering, not a second, divergent implementation.

### Cache Strategy with Invalidation

**REQ-073-006**: Composed responses are cached per `(tenant, locale, currency, page-specific key)`; a vendor-suspension event invalidates every cached page containing that vendor's products.
- Acceptance: A vendor suspended mid-session has their products removed from previously-cached pages within one invalidation cycle, not left stale until natural cache expiry.

## Compliance Gaps

| Gap | Source | Severity |
|---|---|---|
| Doc's main section describes `StorefrontPage`/`StorefrontMenu` CRUD that duplicates CMS's (043) already-real, already-implemented `CmsPage`/`NavigationMenu` concept | Documentation drift (duplicate-ownership conflict, second occurrence this rollout after earlier import-job documentation) | Resolved — CMS's real implementation used; Storefront's own page/menu tables left unbuilt (dead schema) |
| Main section's "Route files" line omits `user-api.php`, contradicting its own "API Endpoints" section and the Brief's entire premise | Documentation drift | Resolved — `user-api.php` and public routes are in scope |
| No `StorefrontPageTemplate`-equivalent enum needed (deferred, since pages aren't built here) | N/A | N/A |

## Success Criteria

- Every composed page response contains only published/active/approved-vendor content.
- No composed response ever leaks `tenant_id`.
- A single product-detail request returns variants, price, stock, reviews, related items, and SEO metadata in one round trip.
- Maintenance mode hides the storefront from guests while preserving admin access.
- A vendor suspension is reflected in cached pages promptly, not after natural expiry.

## Tenant Isolation Rules

- `storefront_settings` is tenant-scoped via `tenant_id` (unique per
  tenant), always resolved from context.
- Every composed response is scoped to the one resolved tenant (domain/
  header) — no cross-tenant data ever appears in a single response.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| `StorefrontSettings` | A tenant's storefront-wide configuration (announcement bar, maintenance mode, branding) | Yes (one row per tenant) |

`StorefrontPage`/`StorefrontPageTranslation`/`StorefrontMenu`/
`StorefrontMenuItem` are explicitly **not** built out in this spec — dead
schema per the duplicate-ownership resolution above.

## Reference Modules

- `Cms` (`043-cms`) — the real, already-implemented pages/menus this spec's composition layer reads from instead of duplicating.
- `Dashboard` (`063-dashboard`) — the "compose from already-real producers, don't rebuild what exists" resolution philosophy, applied here to an even more direct duplicate-schema case.
- `Seo` (`072-seo`) / `Review` (`071-review`) / `Banner` (already real, `038-banner-audit`) — the real data sources this spec's composition endpoints aggregate.

## Documentation Sources

- `documentation/modules/storefront.md`
- `.specify/memory/constitution.md`
- `Modules/Cms/App/Models/{CmsPage,NavigationMenu}.php` and their migrations (confirm the real, duplicate-concept implementation)
- `specs/043-cms/spec.md` (the real pages/menus implementation this composition layer consumes)

## Edge Cases

- A product with no reviews yet — the composed PDP response includes an
  empty rating summary (0 reviews, `null` average), not a missing `reviews`
  key.
- A tenant with `maintenance_mode` on but no `maintenance_message` set — a
  sensible default message is returned, never a blank 503 body.
- A home-page composition request for a tenant with zero active banners —
  returns an empty banners array, not an error.

## Assumptions

- `StorefrontPage`/`StorefrontMenu`/`StorefrontMenuItem` remain unbuilt,
  unused schema in this pass — a future decision (dropping the tables vs.
  keeping them as a documented dead-end) is left to a human, not resolved
  here, since dropping a migration this rollout didn't create is a larger
  decision than this spec's own scope.
- `RecommendationEngine`'s (070) frequently-bought-together/personalized
  capabilities are not composed into the PDP response, since they're
  themselves deferred (return the "not yet available" shape) — only its
  real related-products capability is used.
- Vendor microstore pages (doc's own listed open decision, "Phase 2 or 3")
  are out of scope entirely.

## Dependencies

- **Requires**: `Product`, `Cms` (043), `Banner` (038), `Seo` (072), `Review` (071), `RecommendationEngine` (070), `Inventory` (all already real).
- **Enables**: A headless frontend can now render home/PDP/PLP from single composed responses instead of orchestrating multiple API calls itself.

## Out of Scope

- `StorefrontPage`/`StorefrontMenu`/`StorefrontMenuItem` CRUD — dead, duplicate schema; CMS's real implementation is used instead.
- Vendor microstore pages — doc's own listed Phase 2/3 open decision.
- SSR/edge caching strategy (doc's own listed open decision) — this spec builds application-level caching (per tenant/locale/currency); infrastructure-level edge caching is a separate, later decision.
- Dropping or migrating away from the unused `StorefrontPage`/`StorefrontMenu` tables — a human decision, not made here.

## Clarifications

### Session 2026-07-11

- Q: Given CMS (043) already has real, functionally-identical page/menu tables and a working service, should this spec (A) build out Storefront's own separate StorefrontPage/StorefrontMenu CRUD as literally described in the doc's main section, or (B) treat that as a duplicate-ownership documentation error and have the composition layer consume CMS's real implementation instead, building only the genuinely distinct StorefrontSettings and composition/BFF layer? → A: (B) Consume CMS's real implementation; building a second, parallel pages/menus CRUD stack for the same concept would create exactly the kind of dual-implementation drift risk already resolved once this session for earlier import-job documentation's overlapping import-job tables — the Business Feature Brief's own distinct definition of Storefront's responsibility (composition, not content authoring) confirms this is the correct, narrower scope.
